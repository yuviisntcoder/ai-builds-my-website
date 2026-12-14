<?php

namespace App\Http\Controllers;

use App\Exceptions\AiUnavailableException;
use App\Models\GenerationLog;
use App\Models\Project;
use App\Services\FactExtractor;
use App\Services\SiteGenerator;
use App\Services\SourceReader;
use App\Services\WebSearcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    // SINGLE fields me ek hi jawab confirm hota hai; MULTI fields me kai options tick ho sakte hain.
    private const SINGLE = ['phone', 'email', 'address', 'hours'];

    private const MULTI = ['service', 'about'];

    // Website ke har section me sirf yehi form fields edit karne ki permission hai.
    private const EDITABLE = [
        'hero' => ['headline', 'tagline'],
        'about' => ['text'],
        'contact' => ['phone', 'email', 'address', 'hours'],
    ];

    /*
     * Naya project banane wala form dikhata hai.
     * view(...) Blade template ko return karta hai; yahan abhi database me kuch save nahi hota.
     */
    public function create()
    {
        return view('projects.create');
    }

    /*
     * Form se aaye business details, links aur files ko process karta hai.
     * Flow: validate input -> project banana -> sources save karna -> project page par bhejna.
     */
    public function store(Request $request)
    {
        // Validation fail hui to Laravel errors ke saath form par wapas bhejta hai.
        $data = $request->validate([
            'business_name' => 'required|string|max:150',
            'city' => 'required|string|max:100',
            'instagram' => 'nullable|url|max:500',
            'facebook' => 'nullable|url|max:500',
            'google_listing' => 'nullable|url|max:1000',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,txt|max:5120',
        ]);

        // Naya project aur uska random private token banate hain.
        $project = Project::create([
            'token' => Str::random(40),
            'business_name' => $data['business_name'],
            'city' => $data['city'],
        ]);

        // Optional social links ko label ke saath list me rakhte hain; khali input null hota hai.
        $links = [
            'Instagram' => $data['instagram'] ?? null,
            'Facebook' => $data['facebook'] ?? null,
            'Google Business listing' => $data['google_listing'] ?? null,
        ];
        foreach ($links as $label => $url) {
            if ($url) {
                // sources() project ke saath related source record banata hai.
                // "new" status ka matlab hai source abhi read/process nahi hua.
                $project->sources()->create([
                    'type' => 'link', 'label' => $label, 'location' => $url, 'status' => 'new',
                ]);
            }
        }

        // Har uploaded file public disk par save hoti hai; path aur metadata source ke roop me store hote hain.
        foreach ($request->file('files', []) as $file) {
            $path = $file->store("uploads/{$project->id}", 'public');
            $project->sources()->create([
                'type' => 'file',
                'label' => $file->getClientOriginalName(),
                'location' => $path,
                'status' => 'new',
            ]);
        }

        // Token URL ke zariye owner ko uske project page par bhejte hain.
        return redirect()->route('projects.show', $project->token);
    }

    /*
     * Project ki details aur source se nikle facts page ko deta hai.
     * Eager loading se related records pehle load hote hain, aur suggested web results alag dikhte hain.
     */
    public function show(string $token)
    {
        $project = $this->find($token);
        $project->load(['sources', 'facts.source', 'sections']);

        // Web search ke suggestions tab tak sirf suggestions hain jab tak owner unhe choose na kare.
        $suggested = $project->sources->where('type', 'web')->where('status', 'suggested');

        return view('projects.show', [
            'project' => $project,
            'suggested' => $suggested,
            'single' => self::SINGLE,
            'multi' => self::MULTI,
        ]);
    }

    /*
     * Project ke naye links/files read karta hai, zarurat par ek baar web search karta hai,
     * phir readable sources se facts nikalta hai.
     */
    public function gather(string $token, SourceReader $reader, WebSearcher $searcher)
    {
        set_time_limit(120);
        $project = $this->find($token);

        // Sirf "new" sources padhte hain; pehle se process hue sources dobara read nahi hote.
        foreach ($project->sources()->where('status', 'new')->get() as $source) {
            $reader->read($source);
        }

        $notice = null;
        // Agar web sources pehle se nahi hain, to business aur city ke basis par search karte hain.
        if (! $project->sources()->where('type', 'web')->exists()) {
            if ($this->saveWebResults($project, $searcher) === 0) {
                $notice = 'The web search found nothing, so please add or paste your details.';
            }
        }

        // Facts extract karne ke baad project ko owner review ke liye mark karte hain.
        $error = $this->extractAll($project);
        $project->update(['status' => 'needs_review']);

        return redirect()->route('projects.show', $token)
            ->with('notice', $notice)->with('error', $error);
    }

    /*
     * Owner ke selected web pages process karta hai.
     * Chune gaye pages read hote hain; baaki suggested pages hata diye jaate hain.
     */
    public function choose(Request $request, string $token, SourceReader $reader)
    {
        set_time_limit(120);
        // IDs integer hone chahiye; list optional hai, isliye owner sab ko unselect bhi kar sakta hai.
        $request->validate(['pick' => 'nullable|array', 'pick.*' => 'integer']);
        $project = $this->find($token);
        $picked = array_map('intval', $request->input('pick', []));

        // Sirf suggested web sources par owner ka selection apply hota hai.
        foreach ($project->sources()->where('type', 'web')->where('status', 'suggested')->get() as $source) {
            if (in_array($source->id, $picked, true)) {
                // Chuna gaya result fresh read ke liye "new" hota hai; purana raw text clear hota hai.
                $source->update(['status' => 'new', 'raw_text' => null]);
                $reader->read($source->fresh());
            } else {
                $source->delete();
            }
        }

        // Accepted sources se facts dobara extract karke review page par wapas aate hain.
        $error = $this->extractAll($project);

        return redirect()->route('projects.show', $token)->with('error', $error);
    }

    /*
     * Jab website se automatic reading block ho, owner us source ki details yahan paste kar sakta hai.
     */
    public function paste(Request $request, string $token)
    {
        set_time_limit(120);
        $project = $this->find($token);
        // Source ID aur pasted text ko database use karne se pehle validate karte hain.
        $data = $request->validate([
            'source_id' => 'required|integer',
            'details' => 'required|string|min:5|max:20000',
        ]);

        // ID isi project ke blocked source ki honi chahiye; warna Laravel 404 deta hai.
        $blocked = $project->sources()->where('status', 'blocked')->findOrFail($data['source_id']);

        // Owner ke text ko naya readable source banate hain aur blocked source ko pasted mark karte hain.
        $project->sources()->create([
            'type' => 'pasted',
            'label' => 'Pasted from '.$blocked->label,
            'status' => 'ok',
            'raw_text' => $data['details'],
        ]);
        $blocked->update(['status' => 'pasted']);

        // Naye text se facts nikal kar result owner ko dikhate hain.
        $error = $this->extractAll($project);

        return redirect()->route('projects.show', $token)->with('error', $error);
    }

    /*
     * Owner ke review decisions save karta hai.
     * Single fields me ek fact ya custom text chunta hai; multi fields me ticked facts confirm hote hain.
     */
    public function review(Request $request, string $token)
    {
        $project = $this->find($token);
        // Form ke arrays aur unke individual values ka expected format check hota hai.
        $request->validate([
            'single' => 'nullable|array',
            'custom' => 'nullable|array',
            'custom.*' => 'nullable|string|max:500',
            'multi' => 'nullable|array',
            'multi.*' => 'integer',
        ]);

        // Phone/email jaise fields me ek hi choice confirm hoti hai.
        foreach (self::SINGLE as $field) {
            $this->confirmSingleField($project, $field, $request);
        }
        // Services/about jaise fields me har ticked fact confirm hota hai.
        $this->confirmTickedFacts($project, array_map('intval', $request->input('multi', [])));

        // Status batata hai ki owner ne facts review kar liye hain.
        $project->update(['status' => 'reviewed']);

        return redirect()->route('projects.show', $token)
            ->with('notice', 'Saved. Only the facts you confirmed will be used for your website.');
    }

    /*
     * Confirmed facts ke basis par website draft generate karta hai.
     * Unconfirmed data use nahi hota, aur AI service unavailable ho to friendly error dikhaya jata hai.
     */
    public function generate(string $token, SiteGenerator $generator)
    {
        set_time_limit(120);
        $project = $this->find($token);

        // Kam se kam ek confirmed fact zaroori hai, warna generation rok kar user ko batate hain.
        if (! $project->facts()->where('status', 'confirmed')->exists()) {
            return redirect()->route('projects.show', $token)
                ->with('error', 'Please confirm at least one fact first.');
        }

        // Laravel type-hint se SiteGenerator inject karta hai; known AI failure ko user-friendly banate hain.
        try {
            $generator->generate($project);
        } catch (AiUnavailableException $e) {
            return redirect()->route('projects.show', $token)->with('error', $e->friendlyMessage());
        }

        // Generation successful hui, isliye project ready hai.
        $project->update(['status' => 'ready']);

        return redirect()->route('projects.show', $token)
            ->with('notice', 'Your website draft is ready below.');
    }

    /*
     * Draft ka private preview dikhata hai; sections na hon to 404 response deta hai.
     */
    public function preview(string $token)
    {
        $project = $this->find($token);
        abort_if($project->sections->isEmpty(), 404);

        return $this->renderSite($project);
    }

    /*
     * Website ko public karta hai.
     * Purana slug maujood ho to wahi rehta hai, warna business name se unique slug banta hai.
     */
    public function publish(string $token)
    {
        $project = $this->find($token);
        abort_if($project->sections->isEmpty(), 404);

        // Pehle se slug ho to URL stable rahe; nahi to unique naam banate hain.
        $slug = $project->slug ?: $this->newUniqueSlug($project->business_name);
        $project->update(['slug' => $slug, 'status' => 'published', 'published_at' => now()]);

        return redirect()->route('projects.show', $token)->with('notice', 'Your website is live.');
    }

    /*
     * Published website ko private karta hai aur status wapas ready par laata hai.
     */
    public function unpublish(string $token)
    {
        $project = $this->find($token);
        $project->update(['status' => 'ready', 'published_at' => null]);

        return redirect()->route('projects.show', $token)->with('notice', 'Your website is now private again.');
    }

    /*
     * Public URL ke slug se sirf published project dhoondh kar website render karta hai.
     * Is route me private project token ki jagah public slug use hota hai.
     */
    public function site(string $slug)
    {
        $project = Project::where('slug', $slug)->where('status', 'published')->firstOrFail();

        return $this->renderSite($project);
    }

    /*
     * Owner ke edited section ka content save karta hai.
     * contentFromRequest section ke allowed fields validate karke content array banata hai.
     */
    public function updateSection(Request $request, string $token, string $key)
    {
        $project = $this->find($token);
        $section = $project->sections()->where('section_key', $key)->firstOrFail();

        $section->update(['content' => $this->contentFromRequest($request, $key)]);

        // URL ka hash browser ko edited section tak scroll karata hai.
        return redirect(route('projects.show', $token).'#section-'.$key)
            ->with('section_msg', ['key' => $key, 'type' => 'notice', 'text' => 'Saved your changes.']);
    }

    /*
     * Sirf requested website section ko confirmed facts se dobara generate karta hai.
     * Allowed section names ki list invalid key ko 404 bana kar rok deti hai.
     */
    public function regenerateSection(string $token, string $key, SiteGenerator $generator)
    {
        set_time_limit(120);
        $project = $this->find($token);
        abort_unless(in_array($key, ['hero', 'about', 'services', 'contact'], true), 404);

        $back = route('projects.show', $token).'#section-'.$key;

        try {
            $generator->generate($project, $key);
        } catch (AiUnavailableException $e) {
            // Generation fail ho to purana section content barkarar rehta hai.
            return redirect($back)
                ->with('section_msg', ['key' => $key, 'type' => 'error', 'text' => $e->friendlyMessage()]);
        }

        return redirect($back)
            ->with('section_msg', ['key' => $key, 'type' => 'notice', 'text' => 'This section was rebuilt from your confirmed facts.']);
    }

    /*
     * Shared helper: private token se project dhoondhta hai.
     * Record na mile to firstOrFail() Laravel ka 404 response deta hai.
     */
    private function find(string $token): Project
    {
        return Project::where('token', $token)->firstOrFail();
    }

    /*
     * Single-answer field (jaise phone) ka review save karta hai.
     * Chuna hua existing/custom fact confirm hota hai aur us field ke baaki candidates reject hote hain.
     */
    private function confirmSingleField(Project $project, string $field, Request $request): void
    {
        // Choice fact ID, "custom" ya "skip" ho sakti hai.
        $choice = $request->input("single.$field");
        $typed = trim((string) $request->input("custom.$field", ''));
        if ($choice === null && $typed === '') {
            return; // Is field ka jawab nahi aaya, isliye uske existing facts nahi badalte.
        }
        if ($choice === 'custom' && $typed === '') {
            return; // Custom option choona gaya par text nahi likha; galti se sab candidates reject mat karo.
        }

        // Rejected facts ko choices se bahar rakhte hain; abhi tak ke valid candidates load hote hain.
        $facts = $project->facts()->where('field', $field)->where('status', '!=', 'rejected')->get();
        $keep = null;

        if ($choice !== 'skip') {
            if (ctype_digit((string) $choice)) {
                // Numeric choice ID se isi field ke matching fact ko select karte hain.
                $keep = $facts->firstWhere('id', (int) $choice);
            } elseif ($typed !== '') {
                // Owner ka custom jawab naya confirmed fact hai, isliye iska source nahi hota.
                $keep = $project->facts()->create([
                    'field' => $field, 'value' => $typed, 'status' => 'confirmed',
                ]);
            }
        }

        // Sirf selected fact confirm; baaki candidates reject. "skip" par sab candidates reject hote hain.
        foreach ($facts as $fact) {
            $fact->update(['status' => $keep && $fact->id === $keep->id ? 'confirmed' : 'rejected']);
        }
    }

    /*
     * Multi-answer fields (services/about) ke ticked facts confirm karta hai.
     * Jo candidate tick nahi hua, woh reject ho jata hai.
     */
    private function confirmTickedFacts(Project $project, array $tickedIds): void
    {
        $facts = $project->facts()->whereIn('field', self::MULTI)->where('status', '!=', 'rejected')->get();

        foreach ($facts as $fact) {
            $fact->update(['status' => in_array($fact->id, $tickedIds, true) ? 'confirmed' : 'rejected']);
        }
    }

    /*
     * Web search ke results ko untrusted "suggested" sources ke roop me save karta hai.
     * Return value batati hai ki kitne naye results save hue.
     */
    private function saveWebResults(Project $project, WebSearcher $searcher): int
    {
        try {
            $results = $searcher->search("{$project->business_name} {$project->city}");
        } catch (\Throwable $e) {
            return 0; // Search fail hui to owner se details add/paste karne ko kaha ja sakta hai.
        }

        // Pehle se maujood URLs note karte hain, taaki duplicate source na bane.
        $known = $project->sources()->pluck('location')->all();
        $saved = 0;

        foreach ($results as $r) {
            if (in_array($r['url'], $known)) {
                continue;
            }
            // Result tabhi aage process hoga jab owner confirm kare; abhi ise trusted nahi maana gaya.
            $project->sources()->create([
                'type' => 'web',
                'label' => $r['title'],
                'location' => $r['url'],
                'status' => 'suggested',
                'raw_text' => $r['snippet'],
            ]);
            $known[] = $r['url'];
            $saved++;
        }

        return $saved;
    }

    private function newUniqueSlug(string $businessName): string
    {
        $base = Str::slug($businessName) ?: 'site';

        do {
            $slug = $base.'-'.Str::lower(Str::random(5));
        } while (Project::where('slug', $slug)->exists());

        return $slug;
    }

    /*
     * Section ke form inputs ko database me save hone wale content array me badalta hai.
     * Har section ka allowed input alag hai; unknown section ko 404 milta hai.
     */
    private function contentFromRequest(Request $request, string $key): array
    {
        if ($key === 'services') {
            // Services textarea ki lines ko trim karte hain aur zyada se zyada 30 items rakhte hain.
            $request->validate(['items' => 'nullable|string|max:3000']);
            $lines = preg_split('/\R/', (string) $request->input('items', ''));
            $items = array_values(array_filter(array_map('trim', $lines)));

            return ['items' => array_slice($items, 0, 30)];
        }

        abort_unless(isset(self::EDITABLE[$key]), 404);

        // Sirf EDITABLE constant me listed fields validate aur accept hote hain.
        $boxes = self::EDITABLE[$key];
        $request->validate(array_fill_keys($boxes, 'nullable|string|max:1000'));

        // Khali value content me nahi jaati, taaki website par woh box dikhaya na jaaye.
        $content = [];
        foreach ($boxes as $box) {
            $value = trim((string) $request->input($box, ''));
            if ($value !== '') {
                $content[$box] = $value;
            }
        }

        return $content;
    }

    /*
     * Preview aur public page dono ke liye ek hi Blade template use karta hai.
     * Sections ko section_key ke naam se key karta hai, jisse view unhe aasani se dhoondh sake.
     */
    private function renderSite(Project $project)
    {
        return view('site', [
            'project' => $project,
            'sections' => $project->sections->keyBy('section_key'),
        ]);
    }

    /*
     * Har readable source se facts extract karta hai.
     * Is flow ko dobara chalaya ja sakta hai; extractor duplicate facts se bachne ke liye bana hai.
     */
    private function extractAll(Project $project): ?string
    {
        $extractor = app(FactExtractor::class);

        try {
            // Sirf "ok" sources jinke paas raw text hai extractor ko diye jaate hain.
            foreach ($project->sources()->where('status', 'ok')->whereNotNull('raw_text')->get() as $source) {
                $extractor->extract($source);
            }
        } catch (AiUnavailableException $e) {
            // Existing data safe rehta hai; failure log karke user ke liye friendly message return hota hai.
            GenerationLog::create([
                'project_id' => $project->id,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return $e->friendlyMessage();
        }

        return null;
    }
}
