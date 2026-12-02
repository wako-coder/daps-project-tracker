<?php

namespace Tests\Feature\Budget;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Budget\Budget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $member;

    private User $viewer;

    private Organization $other;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);

        $this->outsider = User::factory()->create();
        $this->other = $this->organizationWith($this->outsider);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}/settings/budget-categories{$path}";
    }

    private function category(string $name): BudgetCategory
    {
        return $this->organization->budgetCategories()->where('name', $name)->sole();
    }

    /** @return list<string> */
    private function names(): array
    {
        return $this->organization->budgetCategories()->pluck('name')->all();
    }

    public function test_an_admin_sees_the_list_in_order_with_how_much_each_category_is_used(): void
    {
        $project = Project::factory()->for($this->organization)->create(['budget_santim' => 500_00]);
        Budget::revise($project, [$this->category('Labour')->id => 300_00, $this->category('Other')->id => 200_00]);
        Expense::factory()->for($project)->approved()->count(2)->create(['budget_category_id' => $this->category('Labour')->id]);
        $this->category('Transport')->update(['archived_at' => now()]);

        $response = $this->actingAs($this->admin)->get($this->url())->assertOk();

        $response->assertSeeInOrder(['Labour', 'In 1 budget', '2 expenses', 'Materials', 'In no budget', 'No expenses', 'Equipment', 'Subcontractors', 'Permits and fees', 'Other', 'Archived categories', 'Transport']);
        $response->assertSee('cannot be renamed or archived');
        // Never a delete.
        $response->assertDontSee('name="_method" value="DELETE"', false);
    }

    public function test_an_admin_and_the_owner_can_add_a_category_at_the_end(): void
    {
        $this->actingAs($this->admin)->post($this->url(), ['name' => 'Insurance'])->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->actingAs($this->owner)->post($this->url(), ['name' => 'Consultants'])->assertSessionHasNoErrors()->assertRedirect($this->url());

        $this->assertSame([...BudgetCategory::DEFAULTS, 'Insurance', 'Consultants'], $this->names());

        $audit = AuditEvent::where('action', 'budget_category.created')->orderBy('id')->get();
        $this->assertSame(['Insurance', 'Consultants'], $audit->pluck('subject_label')->all());
        $this->assertSame([$this->admin->id, $this->owner->id], $audit->pluck('actor_id')->all());
        $this->assertSame($this->organization->id, $audit[0]->organization_id);
    }

    public function test_a_name_is_required_short_and_unique_whatever_the_case(): void
    {
        $this->actingAs($this->admin);

        $this->post($this->url(), ['name' => ''])->assertSessionHasErrors('name');
        $this->post($this->url(), ['name' => str_repeat('a', 81)])->assertSessionHasErrors('name');
        $this->post($this->url(), ['name' => ['x']])->assertSessionHasErrors('name');
        $this->post($this->url(), ['name' => 'labour'])->assertSessionHasErrors(['name' => 'This organization already has a budget category with that name.']);
        $this->post($this->url(), ['name' => 'OTHER'])->assertSessionHasErrors('name');

        $materials = $this->category('Materials');
        $this->put($this->url("/{$materials->id}"), ['name' => 'LABOUR'])->assertSessionHasErrorsIn("category{$materials->id}", ['name']);

        $this->assertSame(BudgetCategory::DEFAULTS, $this->names());
        $this->assertSame(0, AuditEvent::where('action', 'like', 'budget_category.%')->count());

        // The same name may be used by another organization, and a category may change its own case.
        $this->post($this->url(), ['name' => str_repeat('a', 80)])->assertSessionHasNoErrors();
        $this->put($this->url("/{$materials->id}"), ['name' => 'MATERIALS'])->assertSessionHasNoErrors();
        $this->assertSame('MATERIALS', $materials->fresh()->name);
    }

    public function test_a_category_can_be_renamed(): void
    {
        $labour = $this->category('Labour');

        $this->actingAs($this->admin)->put($this->url("/{$labour->id}"), ['name' => 'Wages'])->assertSessionHasNoErrors()->assertRedirect($this->url());

        $this->assertSame('Wages', $labour->fresh()->name);

        $audit = AuditEvent::where('action', 'budget_category.updated')->sole();
        $this->assertSame(['name' => ['Labour', 'Wages']], $audit->changes);
        $this->assertSame([$labour->id, $this->admin->id], [$audit->subject_id, $audit->actor_id]);

        // Saving the same name again records nothing.
        $this->put($this->url("/{$labour->id}"), ['name' => 'Wages'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditEvent::where('action', 'budget_category.updated')->count());
    }

    public function test_a_category_can_be_moved_up_and_down(): void
    {
        $this->actingAs($this->admin);
        $materials = $this->category('Materials');

        $this->put($this->url("/{$materials->id}"), ['move' => 'up'])->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertSame(['Materials', 'Labour', 'Equipment'], array_slice($this->names(), 0, 3));

        // Already first: nothing moves and nothing more is recorded.
        $this->put($this->url("/{$materials->id}"), ['move' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame(['Materials', 'Labour', 'Equipment'], array_slice($this->names(), 0, 3));
        $this->assertSame(1, AuditEvent::where('action', 'budget_category.updated')->count());
        $this->assertSame(['position' => [1, 0]], AuditEvent::where('action', 'budget_category.updated')->sole()->changes);

        $this->put($this->url("/{$materials->id}"), ['move' => 'down'])->assertSessionHasNoErrors();
        $this->put($this->url("/{$materials->id}"), ['move' => 'down'])->assertSessionHasNoErrors();
        $this->assertSame(['Labour', 'Equipment', 'Materials', 'Subcontractors'], array_slice($this->names(), 0, 4));

        // Archived categories are a list of their own: moving skips over them.
        $this->category('Subcontractors')->update(['archived_at' => now()]);
        $this->put($this->url("/{$materials->id}"), ['move' => 'down'])->assertSessionHasNoErrors();
        $this->assertSame(['Labour', 'Equipment', 'Transport', 'Subcontractors', 'Materials'], array_slice($this->names(), 0, 5));

        $this->put($this->url("/{$materials->id}"), ['move' => 'sideways'])->assertSessionHasErrorsIn("category{$materials->id}", ['move']);

        // "Other" may be moved, though not renamed.
        $other = $this->category('Other');
        $this->put($this->url("/{$other->id}"), ['move' => 'up'])->assertSessionHasNoErrors();
        $this->assertSame(['Other', 'Permits and fees'], array_slice($this->names(), -2));
    }

    public function test_a_category_can_be_archived_and_restored_and_keeps_its_history(): void
    {
        $project = Project::factory()->for($this->organization)->create(['budget_santim' => 0]);
        $labour = $this->category('Labour');
        Budget::revise($project, [$labour->id => 100_00]);
        $expense = Expense::factory()->for($project)->approved()->create(['budget_category_id' => $labour->id]);

        $this->actingAs($this->admin);

        $this->post($this->url("/{$labour->id}/archive"))->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertNotNull($labour->fresh()->archived_at);
        $this->assertNotContains('Labour', $this->organization->budgetCategories()->active()->pluck('name')->all());

        // It stays on the budget and the expense.
        $this->assertSame(100_00, $project->budgetLines()->where('budget_category_id', $labour->id)->value('amount_santim'));
        $this->assertSame($labour->id, $expense->fresh()->budget_category_id);

        // Archiving twice records it once.
        $this->post($this->url("/{$labour->id}/archive"))->assertRedirect($this->url());

        $this->post($this->url("/{$labour->id}/unarchive"))->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertNull($labour->fresh()->archived_at);
        $this->post($this->url("/{$labour->id}/unarchive"))->assertRedirect($this->url());

        $this->assertSame(
            ['budget_category.archived', 'budget_category.unarchived'],
            AuditEvent::where('subject_type', 'budget_category')->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_the_other_category_can_be_neither_renamed_nor_archived(): void
    {
        $other = $this->category('Other');
        $bag = "category{$other->id}";

        $this->actingAs($this->owner);

        $this->put($this->url("/{$other->id}"), ['name' => 'Miscellaneous'])
            ->assertSessionHasErrorsIn($bag, ['name' => 'The "Other" category cannot be renamed: budgets given as one total are kept there.']);
        $this->put($this->url("/{$other->id}"), ['name' => 'other'])->assertSessionHasErrorsIn($bag, ['name']);
        $this->post($this->url("/{$other->id}/archive"))
            ->assertSessionHasErrorsIn($bag, ['name' => 'The "Other" category cannot be archived: budgets given as one total are kept there.']);

        $other->refresh();
        $this->assertSame(['Other', null], [$other->name, $other->archived_at]);
        $this->assertSame(0, AuditEvent::where('subject_type', 'budget_category')->count());

        // The refusal is shown on the page.
        $this->from($this->url())->followingRedirects()->post($this->url("/{$other->id}/archive"))
            ->assertOk()->assertSee('category cannot be archived');
    }

    public function test_a_member_and_a_viewer_cannot_manage_categories(): void
    {
        $labour = $this->category('Labour');
        $archived = $this->category('Transport');
        $archived->update(['archived_at' => now()]);

        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user);

            $this->get($this->url())->assertForbidden();
            $this->post($this->url(), ['name' => 'Insurance'])->assertForbidden();
            $this->put($this->url("/{$labour->id}"), ['name' => 'Wages'])->assertForbidden();
            $this->put($this->url("/{$labour->id}"), ['move' => 'down'])->assertForbidden();
            $this->post($this->url("/{$labour->id}/archive"))->assertForbidden();
            $this->post($this->url("/{$archived->id}/unarchive"))->assertForbidden();
        }

        $this->assertSame(BudgetCategory::DEFAULTS, $this->names());
        $this->assertNull($labour->fresh()->archived_at);
        $this->assertNotNull($archived->fresh()->archived_at);
        $this->assertSame(0, AuditEvent::where('subject_type', 'budget_category')->count());
    }

    public function test_another_organizations_category_is_not_found(): void
    {
        $foreign = $this->other->budgetCategories()->where('name', 'Labour')->sole();
        $foreign->update(['archived_at' => null]);

        $this->actingAs($this->admin);

        $this->put($this->url("/{$foreign->id}"), ['name' => 'Hijacked'])->assertNotFound();
        $this->put($this->url("/{$foreign->id}"), ['move' => 'down'])->assertNotFound();
        $this->post($this->url("/{$foreign->id}/archive"))->assertNotFound();
        $this->post($this->url("/{$foreign->id}/unarchive"))->assertNotFound();
        $this->put($this->url('/abc'), ['name' => 'Hijacked'])->assertNotFound();

        $foreign->refresh();
        $this->assertSame(['Labour', null, 0], [$foreign->name, $foreign->archived_at, $foreign->position]);
    }

    public function test_an_outsider_gets_404(): void
    {
        $labour = $this->category('Labour');

        $this->actingAs($this->outsider);

        $this->get($this->url())->assertNotFound();
        $this->post($this->url(), ['name' => 'Insurance'])->assertNotFound();
        $this->put($this->url("/{$labour->id}"), ['name' => 'Wages'])->assertNotFound();
        $this->post($this->url("/{$labour->id}/archive"))->assertNotFound();
        $this->post($this->url("/{$labour->id}/unarchive"))->assertNotFound();

        $this->assertSame(BudgetCategory::DEFAULTS, $this->names());
    }
}
