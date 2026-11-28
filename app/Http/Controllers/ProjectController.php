<?php

namespace App\Http\Controllers;

use App\Services\SiteGenerator;
use App\Exceptions\AiUnavailableException;
use App\Models\GenerationLog;
use App\Models\Project;
use App\Services\FactExtractor;
use App\Services\SourceReader;
use App\Services\WebSearcher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProjectController extends Controller
{     // one answer per field, or many ticks
    private const SINGLE = ['phone', 'email', 'address', 'hours'];
    private const MULTI = ['service', 'about'];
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

                $single = self::SINGLE;
        $multi = self::MULTI;

        return view('projects.show', compact('project', 'suggested', 'single', 'multi'));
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
        if (!$project->sources()->where('type', 'web')->exists()) {
            try {
                $results = $searcher->search("{$project->business_name} {$project->city}");
            } catch (\Throwable $e) {
                $results = []; // search down, we just ask the owner instead
            }

            $known = $project->sources()->pluck('location')->all();
            $found = 0;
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
                $found++;
            }
            if ($found === 0) {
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
            $choice = $request->input("single.$field"); // a fact id, "custom" or "skip"
            $typed = trim((string) $request->input("custom.$field", ''));
            if ($choice === null && $typed === '') {
                continue; // nothing answered for this field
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
        $ticked = array_map('intval', $request->input('multi', []));
        $facts = $project->facts()->whereIn('field', self::MULTI)->where('status', '!=', 'rejected')->get();
        foreach ($facts as $fact) {
            $fact->update(['status' => in_array($fact->id, $ticked, true) ? 'confirmed' : 'rejected']);
        }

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

    private function find(string $token): Project
    {
        return Project::where('token', $token)->firstOrFail();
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