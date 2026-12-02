<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Search\Search;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private Project $project;

    private Task $rewiring;

    private Task $painting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Marta Member']), Role::Member);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Road']);
        $this->rewiring = Task::factory()->for($this->project)->create(['title' => 'Electrical rewiring', 'description' => 'Replace the old copper cables', 'assignee_id' => $this->member->id]);
        $this->painting = Task::factory()->for($this->project)->create(['title' => 'Interior painting']);
    }

    private function search(string $term, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->member)->get(route('search.index', [$this->organization, 'q' => $term]));
    }

    public function test_a_task_is_found_by_its_reference_in_any_letter_case(): void
    {
        $this->assertSame('BOL-2', $this->painting->reference());

        foreach (['BOL-2', 'bol-2', 'Bol-2'] as $term) {
            $this->search($term)->assertOk()->assertSee('Interior painting')->assertSee('BOL-2')->assertDontSee('Electrical rewiring');
        }

        $this->search('BOL-99')->assertOk()->assertDontSee('Interior painting')->assertSee('Nothing found');
        $this->search('XYZ-2')->assertOk()->assertDontSee('Interior painting');
    }

    public function test_the_referenced_task_is_listed_before_tasks_that_only_mention_it(): void
    {
        $mention = Task::factory()->for($this->project)->create(['title' => 'Follow up on BOL 2 and BOL 2 again']);

        $this->search('bol-2')->assertOk()->assertSeeInOrder(['Interior painting', $mention->title]);
    }

    public function test_a_bare_number_finds_tasks_with_that_number_in_any_project(): void
    {
        $second = Project::factory()->for($this->organization)->create(['name' => 'Kazanchis Tower']);
        Task::factory()->for($second)->create(['title' => 'Site survey']);
        Task::factory()->for($second)->create(['title' => 'Soil test']);

        $this->search('2')->assertOk()
            ->assertSee('Interior painting')->assertSee('Soil test')
            ->assertDontSee('Electrical rewiring')->assertDontSee('Site survey');
    }

    public function test_tasks_are_found_by_the_beginning_of_a_word(): void
    {
        $this->search('rewir')->assertOk()->assertSee('Electrical rewiring')->assertDontSee('Interior painting');
        $this->search('REWIR')->assertOk()->assertSee('Electrical rewiring');
        $this->search('plumbing')->assertOk()->assertDontSee('Electrical rewiring')->assertSee('Nothing found');
    }

    public function test_every_word_of_a_query_must_match(): void
    {
        $this->search('electr rewiring')->assertOk()->assertSee('Electrical rewiring');
        $this->search('rewiring, electrical!')->assertOk()->assertSee('Electrical rewiring');
        $this->search('electrical painting')->assertOk()->assertDontSee('Electrical rewiring')->assertDontSee('Interior painting');
    }

    public function test_tasks_are_found_by_text_in_their_description(): void
    {
        $this->search('copper cab')->assertOk()->assertSee('Electrical rewiring')->assertDontSee('Interior painting');
    }

    public function test_amharic_text_is_searchable(): void
    {
        Task::factory()->for($this->project)->create(['title' => 'የኤሌክትሪክ መስመር ዝርጋታ', 'description' => 'አሮጌ ገመዶችን መቀየር']);

        $this->search('የኤሌክትሪክ')->assertOk()->assertSee('የኤሌክትሪክ መስመር ዝርጋታ')->assertDontSee('Interior painting');
        $this->search('የኤሌክ')->assertOk()->assertSee('የኤሌክትሪክ መስመር ዝርጋታ');
        $this->search('ገመዶችን መቀየር')->assertOk()->assertSee('የኤሌክትሪክ መስመር ዝርጋታ');
        $this->search('ቧንቧ')->assertOk()->assertDontSee('የኤሌክትሪክ መስመር ዝርጋታ');
    }

    public function test_projects_are_found_by_name_and_by_code(): void
    {
        Project::factory()->for($this->organization)->create(['name' => 'Kazanchis Tower', 'code' => 'KZT']);

        $this->search('bole ro')->assertOk()->assertSee('Bole Road')->assertDontSee('Kazanchis Tower');
        $this->search('kzt')->assertOk()->assertSee('Kazanchis Tower')->assertDontSee('Bole Road');
        $this->search('TOWER')->assertOk()->assertSee('Kazanchis Tower');
    }

    public function test_at_most_ten_projects_are_listed(): void
    {
        foreach (range(1, 12) as $n) {
            Project::factory()->for($this->organization)->create(['name' => sprintf('Depot %02d', $n)]);
        }

        $this->search('depot')->assertOk()->assertSee('Depot 10')->assertDontSee('Depot 11')
            ->assertViewHas('projects', fn ($projects) => $projects->count() === 10);
    }

    public function test_percent_and_underscore_are_matched_literally(): void
    {
        Project::factory()->for($this->organization)->create(['name' => '100% handover']);
        Project::factory()->for($this->organization)->create(['name' => 'snake_case depot']);
        Project::factory()->for($this->organization)->create(['name' => 'snakeXcase depot']);

        $this->search('%')->assertOk()->assertSee('100% handover')->assertDontSee('Bole Road')->assertDontSee('snake_case depot');
        $this->search('e_c')->assertOk()->assertSee('snake_case depot')->assertDontSee('snakeXcase depot');
        $this->search('_')->assertOk()->assertSee('snake_case depot')->assertDontSee('Bole Road');
    }

    public function test_special_characters_never_cause_an_error(): void
    {
        $terms = ["'", "''", ':', '&', '|', '!', '(', ')', '\\', '\\\\', '<->', ':*', '*', '-', '--', 'a & | b', "rewir' | 'x", '!rewiring', '(rewiring', 'rewiring:*)', 'a\\', "\0", '%_\\', '"', '<b>', 'BOL-', '-2', '99999999999999999999', 'BOL-99999999999999999999', '😀', "\u{200B}"];

        foreach ($terms as $term) {
            $this->search($term)->assertOk();
        }

        // An array instead of a string, and bytes that are not valid UTF-8.
        $this->actingAs($this->member)->get(route('search.index', $this->organization).'?q[]=a&q[]=b')->assertOk();
        $this->actingAs($this->member)->get(route('search.index', $this->organization).'?q=%ff%fe')->assertOk();

        // Operators are stripped; the words that remain must all match.
        $this->search("rewiring' & !(electrical | x):*")->assertOk()->assertDontSee('Electrical rewiring');
        $this->search('!(rewiring) & electrical:*')->assertOk()->assertSee('Electrical rewiring');
    }

    public function test_the_term_is_shown_back_escaped(): void
    {
        $this->search('<script>alert(1)</script>')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_a_long_term_is_cut_to_one_hundred_characters(): void
    {
        $this->search(str_repeat('a', 150))->assertOk()->assertViewHas('term', str_repeat('a', 100));
        $this->search(str_repeat('ሀ', 150))->assertOk()->assertViewHas('term', str_repeat('ሀ', 100));
    }

    public function test_an_empty_query_shows_a_prompt(): void
    {
        $this->actingAs($this->member)->get(route('search.index', $this->organization))
            ->assertOk()->assertSee('Type a word')->assertDontSee('Electrical rewiring');

        $this->search('   ')->assertOk()->assertSee('Type a word');
    }

    public function test_results_show_the_count_project_status_and_assignee(): void
    {
        $this->search('rewiring')->assertOk()
            ->assertSee('1 found')
            ->assertSee('BOL-1')
            ->assertSee('Bole Road')
            ->assertSee('To do')
            ->assertSee('Marta Member')
            ->assertSee(route('projects.show', [$this->organization, $this->project]), false);

        $this->search('painting')->assertOk()->assertSee('Unassigned');
    }

    public function test_results_never_include_another_organizations_projects_or_tasks(): void
    {
        $other = Organization::factory()->create();
        $foreignProject = Project::factory()->for($other)->create(['name' => 'Bole Road Foreign', 'code' => 'BOL']);
        Task::factory()->for($foreignProject)->create(['title' => 'Foreign rewiring first']);
        Task::factory()->for($foreignProject)->create(['title' => 'Foreign rewiring second', 'description' => 'copper cables']);

        // A person who belongs to both organizations still sees only the one in the URL.
        $both = $this->addMember($other, $this->addMember($this->organization, User::factory()->create()));

        foreach ([$this->member, $both] as $user) {
            foreach (['rewiring', 'bole', 'BOL', 'BOL-2', '2', 'copper', 'foreign'] as $term) {
                $this->search($term, $user)->assertOk()->assertDontSee('Foreign');
            }
        }

        $this->actingAs($both)->get(route('search.index', [$other, 'q' => 'rewiring']))
            ->assertOk()->assertSee('Foreign rewiring first')->assertDontSee('Electrical rewiring');
    }

    public function test_a_viewer_can_search(): void
    {
        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);

        $this->search('rewiring', $viewer)->assertOk()->assertSee('Electrical rewiring');
    }

    public function test_an_outsider_gets_404(): void
    {
        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->search('rewiring', $outsider)->assertNotFound()->assertDontSee('Electrical rewiring');
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('search.index', [$this->organization, 'q' => 'rewiring']))->assertRedirect('/login');
    }

    public function test_task_results_are_paginated_and_keep_the_term(): void
    {
        foreach (range(1, 30) as $n) {
            Task::factory()->for($this->project)->create(['title' => "Foundation pour {$n}"]);
        }

        $first = $this->search('foundation pour')->assertOk()->assertSee('30 found')
            ->assertViewHas('tasks', fn ($tasks) => $tasks->count() === 25 && $tasks->total() === 30);

        $next = $first->viewData('tasks')->nextPageUrl();
        $this->assertStringContainsString('q=foundation', $next);
        $this->assertStringContainsString('page=2', $next);
        $first->assertSee(e($next), false);

        $this->get($next)->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->count() === 5 && $tasks->currentPage() === 2);
    }

    public function test_the_search_box_is_on_organization_pages_and_keeps_the_term(): void
    {
        $this->actingAs($this->member)->get(route('organizations.show', $this->organization))
            ->assertOk()
            ->assertSee('action="'.route('search.index', $this->organization).'"', false)
            ->assertSee('type="search"', false)
            ->assertSee('<label for="search-q"', false);

        $this->search('copper "cables"')->assertOk()->assertSee('value="copper &quot;cables&quot;"', false);

        $this->actingAs($this->member)->get('/orgs')->assertOk()->assertDontSee('type="search"', false);
    }

    public function test_only_letters_and_digits_reach_the_text_query(): void
    {
        $this->assertSame('rewir:*', Search::tsQuery('rewir'));
        $this->assertSame('copper:* & cables:*', Search::tsQuery("copper & 'cables':*"));
        $this->assertSame('የኤሌክትሪክ:* & መስመር:*', Search::tsQuery('የኤሌክትሪክ፡መስመር።'));
        $this->assertNull(Search::tsQuery("'&|!():*\\ <->"));
        $this->assertSame(['code' => 'BOL', 'number' => 12], Search::reference('bol-12'));
        $this->assertSame(['code' => null, 'number' => 12], Search::reference('12'));
        $this->assertNull(Search::reference('bol-12x'));
        $this->assertNull(Search::reference('bole road'));
    }
}
