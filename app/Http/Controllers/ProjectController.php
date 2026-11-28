<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    // show the empty form
    public function create()
    {
        return view('projects.create');
    }

    // save the project, its links and its files
    public function store(Request $request)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:150',
            'city' => 'required|string|max:100',
            'instagram' => 'nullable|url|max:500',
            'facebook' => 'nullable|url|max:500',
            'google_listing' => 'nullable|url|max:1000',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,txt|max:5120', // 5 MB each
        ]);

        $project = Project::create([
            'token' => Str::random(40),
            'business_name' => $data['business_name'],
            'city' => $data['city'],
        ]);

        // every link the user gave becomes a row in sources
        $links = [
            'Instagram' => $data['instagram'] ?? null,
            'Facebook' => $data['facebook'] ?? null,
            'Google Business listing' => $data['google_listing'] ?? null,
        ];
        foreach ($links as $label => $url) {
            if ($url) {
                $project->sources()->create([
                    'type' => 'link', 'label' => $label, 'location' => $url,
                ]);
            }
        }

        // same for files: save on disk, keep the path in the database
        foreach ($request->file('files', []) as $file) {
            $path = $file->store("uploads/{$project->id}", 'public');
            $project->sources()->create([
                'type' => 'file',
                'label' => $file->getClientOriginalName(),
                'location' => $path,
            ]);
        }

        return redirect()->route('projects.show', $project->token);
    }

    // the private page, found by token (no login)
    public function show(string $token)
    {
        $project = Project::where('token', $token)->with('sources')->firstOrFail();

        return view('projects.show', compact('project'));
    }
}