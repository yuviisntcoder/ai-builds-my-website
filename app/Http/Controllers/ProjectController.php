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
    // one answer per field, or many ticks
    private const SINGLE = ['phone', 'email', 'address', 'hours'];
    private const MULTI = ['service', 'about'];

    // which boxes each section has
    private const EDITABLE = [
        'hero' => ['headline', 'tagline'],
        'about' => ['text'],
        'contact' => ['phone', 'email', 'address', 'hours'],
    ];

    public function create()
    {
        return view('projects.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:150',
            'city' => 'required|string|max:100',
            'instagram' => 'nullable|url|max:500',
            'facebook' => 'nullable|url|max:500',
            'google_listing' => 'nullable|url|max:1000',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,txt|max:5120',
        ]);

        $project = Project::create([
            'token' => Str::random(40),
            'business_name' => $data['business_name'],
            'city' => $data['city'],
        ]);

        // status "new" means: not read yet
        $links = [
            'Instagram' => $data['instagram'] ?? null,
            'Facebook' => $data['facebook'] ?? null,
            'Google Business listing' => $data['google_listing'] ?? null,
        ];
        foreach ($links as $label => $url) {
            if ($url) {
                $project->sources()->create([
                    'type' => 'link', 'label' => $label, 'location' => $url, 'status' => 'new',
                ]);
            }
        }

        foreach ($request->file('files', []) as $file) {
            $path = $file->store("uploads/{$project->id}", 'public');
            $project->sources()->create([
                'type' => 'file',
                'label' => $file->getClientOriginalName(),
                'location' => $path,
                'status' => 'new',
            ]);
        }

        return redirect()->route('projects.show', $project->token);
    }

    public function show(string $token)
    {
        $project = $this->find($token);
        $project->load(['sources', 'facts.source']);

        // web results the owner has not picked yet
        $suggested = $project->sources->where('type', 'web')->where('status', 'suggested');

        return view('projects.show', [
            'project' => $project,
            'suggested' => $suggested,
            'single' => self::SINGLE,
            'multi' => self::MULTI,
        ]);
    }

    // read files and links, search the web once, pull facts out
    public function gather(string $token, SourceReader $reader, WebSearcher $searcher)
    {
        set_time_limit(120);
        $project = $this->find($token);

        foreach ($project->sources()->where('status', 'new')->get() as $source) {
            $reader->read($source);
        }

        $notice = null;
        // the web is searched only once per project
        if (!$project->sources()->where('type', 'web')->exists()) {
            if ($this->saveWebResults($project, $searcher) === 0) {
                $notice = 'The web search found nothing, so please add or paste your details.';
            }
        }

        $error = $this->extractAll($project);
        $project->update(['status' => 'needs_review']);

        return redirect()->route('projects.show', $token)
            ->with('notice', $notice)->with('error', $error);
    }

    // the owner ticked which web pages are really their business
    public function choose(Request $request, string $token, SourceReader $reader)
    {
        set_time_limit(120);
        $request->validate(['pick' => 'nullable|array', 'pick.*' => 'integer']);
        $project = $this->find($token);
        $picked = array_map('intval', $request->input('pick', []));

        foreach ($project->sources()->where('type', 'web')->where('status', 'suggested')->get() as $source) {
            if (in_array($source->id, $picked, true)) {
                $source->update(['status' => 'new', 'raw_text' => null]);
                $reader->read($source->fresh());
            } else {
                $source->delete();
            }
        }

        $error = $this->extractAll($project);

        return redirect()->route('projects.show', $token)->with('error', $error);
    }

    // a site blocked us, so the owner pastes the details by hand
    public function paste(Request $request, string $token)
    {
        set_time_limit(120);
        $project = $this->find($token);
        $data = $request->validate([
            'source_id' => 'required|integer',
            'details' => 'required|string|min:5|max:20000',
        ]);

        $blocked = $project->sources()->where('status', 'blocked')->findOrFail($data['source_id']);

        $project->sources()->create([
            'type' => 'pasted',
            'label' => 'Pasted from ' . $blocked->label,
            'status' => 'ok',
            'raw_text' => $data['details'],
        ]);
        $blocked->update(['status' => 'pasted']);

        $error = $this->extractAll($project);

        return redirect()->route('projects.show', $token)->with('error', $error);
    }

    // the owner decides which facts are true
    public function review(Request $request, string $token)
    {
        $project = $this->find($token);
        $request->validate([
            'single' => 'nullable|array',
            'custom' => 'nullable|array',
            'custom.*' => 'nullable|string|max:500',
            'multi' => 'nullable|array',
            'multi.*' => 'integer',
        ]);

        foreach (self::SINGLE as $field) {
            $this->confirmSingleField($project, $field, $request);
        }
        $this->confirmTickedFacts($project, array_map('intval', $request->input('multi', [])));

        $project->update(['status' => 'reviewed']);

        return redirect()->route('projects.show', $token)
            ->with('notice', 'Saved. Only the facts you confirmed will be used for your website.');
    }

    // builds the website draft from confirmed facts only
    public function generate(string $token, SiteGenerator $generator)
    {
        set_time_limit(120);
        $project = $this->find($token);

        if (!$project->facts()->where('status', 'confirmed')->exists()) {
            return redirect()->route('projects.show', $token)
                ->with('error', 'Please confirm at least one fact first.');
        }

        try {
            $generator->generate($project);
        } catch (AiUnavailableException $e) {
            return redirect()->route('projects.show', $token)->with('error', $e->friendlyMessage());
        }

        $project->update(['status' => 'ready']);

        return redirect()->route('projects.show', $token)
            ->with('notice', 'Your website draft is ready below.');
    }

    // the owner sees the site before it goes public
    public function preview(string $token)
    {
        $project = $this->find($token);
        abort_if($project->sections->isEmpty(), 404);

        return $this->renderSite($project);
    }

    public function publish(string $token)
    {
        $project = $this->find($token);
        abort_if($project->sections->isEmpty(), 404);

        // keep the same address if it was published before
        $slug = $project->slug ?: ((Str::slug($project->business_name) ?: 'site') . '-' . Str::lower(Str::random(5)));
        $project->update(['slug' => $slug, 'status' => 'published', 'published_at' => now()]);

        return redirect()->route('projects.show', $token)->with('notice', 'Your website is live.');
    }

    public function unpublish(string $token)
    {
        $project = $this->find($token);
        $project->update(['status' => 'ready', 'published_at' => null]);

        return redirect()->route('projects.show', $token)->with('notice', 'Your website is now private again.');
    }

    // the public page, anyone with the link can open it, no token
    public function site(string $slug)
    {
        $project = Project::where('slug', $slug)->where('status', 'published')->firstOrFail();

        return $this->renderSite($project);
    }

    // the owner changes the text by hand
    public function updateSection(Request $request, string $token, string $key)
    {
        $project = $this->find($token);
        $section = $project->sections()->where('section_key', $key)->firstOrFail();

        $section->update(['content' => $this->contentFromRequest($request, $key)]);

        // #section-... brings the page back to this section
        return redirect(route('projects.show', $token) . '#section-' . $key)
            ->with('section_msg', ['key' => $key, 'type' => 'notice', 'text' => 'Saved your changes.']);
    }

    // rebuilds just one section, the others stay untouched
    public function regenerateSection(string $token, string $key, SiteGenerator $generator)
    {
        set_time_limit(120);
        $project = $this->find($token);
        abort_unless(in_array($key, ['hero', 'about', 'services', 'contact'], true), 404);

        $back = route('projects.show', $token) . '#section-' . $key;

        try {
            $generator->generate($project, $key);
        } catch (AiUnavailableException $e) {
            // the old text is still there, nothing was lost
            return redirect($back)
                ->with('section_msg', ['key' => $key, 'type' => 'error', 'text' => $e->friendlyMessage()]);
        }

        return redirect($back)
            ->with('section_msg', ['key' => $key, 'type' => 'notice', 'text' => 'This section was rebuilt from your confirmed facts.']);
    }

    private function find(string $token): Project
    {
        return Project::where('token', $token)->firstOrFail();
    }

    // one answer per field: keep the chosen fact, reject the others
    private function confirmSingleField(Project $project, string $field, Request $request): void
    {
        $choice = $request->input("single.$field"); // a fact id, "custom" or "skip"
        $typed = trim((string) $request->input("custom.$field", ''));
        if ($choice === null && $typed === '') {
            return; // nothing answered for this field
        }

        $facts = $project->facts()->where('field', $field)->where('status', '!=', 'rejected')->get();
        $keep = null;

        if ($choice !== 'skip') {
            if (ctype_digit((string) $choice)) {
                $keep = $facts->firstWhere('id', (int) $choice);
            } elseif ($typed !== '') {
                // typed by the owner, so it has no source
                $keep = $project->facts()->create([
                    'field' => $field, 'value' => $typed, 'status' => 'confirmed',
                ]);
            }
        }

        foreach ($facts as $fact) {
            $fact->update(['status' => $keep && $fact->id === $keep->id ? 'confirmed' : 'rejected']);
        }
    }

    // services and about: ticked means confirmed, the rest is rejected
    private function confirmTickedFacts(Project $project, array $tickedIds): void
    {
        $facts = $project->facts()->whereIn('field', self::MULTI)->where('status', '!=', 'rejected')->get();

        foreach ($facts as $fact) {
            $fact->update(['status' => in_array($fact->id, $tickedIds, true) ? 'confirmed' : 'rejected']);
        }
    }

    // searches the web and saves the results as "suggested" sources, returns how many
    private function saveWebResults(Project $project, WebSearcher $searcher): int
    {
        try {
            $results = $searcher->search("{$project->business_name} {$project->city}");
        } catch (\Throwable $e) {
            return 0; // search is down, the owner is asked instead
        }

        $known = $project->sources()->pluck('location')->all();
        $saved = 0;

        foreach ($results as $r) {
            if (in_array($r['url'], $known)) {
                continue;
            }
            // the owner must pick these, nothing is trusted yet
            $project->sources()->create([
                'type' => 'web',
                'label' => $r['title'],
                'location' => $r['url'],
                'status' => 'suggested',
                'raw_text' => $r['snippet'],
            ]);
            $saved++;
        }

        return $saved;
    }

    // turns the form boxes of one section into the content we save
    private function contentFromRequest(Request $request, string $key): array
    {
        if ($key === 'services') {
            $request->validate(['items' => 'nullable|string|max:3000']);
            $lines = preg_split('/\R/', (string) $request->input('items', ''));
            $items = array_values(array_filter(array_map('trim', $lines)));

            return ['items' => array_slice($items, 0, 30)];
        }

        abort_unless(isset(self::EDITABLE[$key]), 404);

        $boxes = self::EDITABLE[$key];
        $request->validate(array_fill_keys($boxes, 'nullable|string|max:1000'));

        // empty boxes are left out so the page just hides them
        $content = [];
        foreach ($boxes as $box) {
            $value = trim((string) $request->input($box, ''));
            if ($value !== '') {
                $content[$box] = $value;
            }
        }

        return $content;
    }

    // one page template for both the preview and the public site
    private function renderSite(Project $project)
    {
        return view('site', [
            'project' => $project,
            'sections' => $project->sections->keyBy('section_key'),
        ]);
    }

    // runs the extractor on every readable source, safe to repeat (no duplicate facts)
    private function extractAll(Project $project): ?string
    {
        $extractor = app(FactExtractor::class);

        try {
            foreach ($project->sources()->where('status', 'ok')->whereNotNull('raw_text')->get() as $source) {
                $extractor->extract($source);
            }
        } catch (AiUnavailableException $e) {
            // keep everything saved, log it, show a friendly message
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