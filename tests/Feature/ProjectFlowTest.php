<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_project_and_its_links(): void
    {
        $response = $this->post('/projects', [
            'business_name' => 'Bright Cafe',
            'city' => 'Jaipur',
            'instagram' => 'https://instagram.com/brightcafe',
        ]);

        $project = Project::firstOrFail();

        $response->assertRedirect(route('projects.show', $project->token));
        $this->assertSame('Bright Cafe', $project->business_name);
        $this->assertSame('Jaipur', $project->city);
        $this->assertDatabaseHas('sources', [
            'project_id' => $project->id,
            'type' => 'link',
            'label' => 'Instagram',
        ]);
    }

    public function test_empty_custom_choice_does_not_reject_existing_facts(): void
    {
        $project = Project::create([
            'token' => str_repeat('a', 40),
            'business_name' => 'Bright Cafe',
            'city' => 'Jaipur',
        ]);
        $fact = Fact::create([
            'project_id' => $project->id,
            'field' => 'phone',
            'value' => '1234567890',
            'status' => 'confirmed',
        ]);

        $this->post("/p/{$project->token}/review", [
            'single' => ['phone' => 'custom'],
            'custom' => ['phone' => ''],
        ]);

        $this->assertSame('confirmed', $fact->fresh()->status);
    }

    public function test_it_publishes_a_project_with_a_unique_slug(): void
    {
        $project = Project::create([
            'token' => str_repeat('b', 40),
            'business_name' => 'Bright Cafe',
            'city' => 'Jaipur',
        ]);
        Section::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'content' => ['headline' => 'Bright Cafe'],
            'position' => 0,
        ]);

        $this->post("/p/{$project->token}/publish")
            ->assertRedirect(route('projects.show', $project->token));

        $this->assertNotNull($project->fresh()->slug);
        $this->assertSame('published', $project->fresh()->status);
    }
}
