<?php

namespace Tests\Feature\Account;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each person chooses the calendar dates are shown in. */
class CalendarPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dates_follow_the_persons_calendar_and_language(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->addMember($organization, User::factory()->create(), Role::Owner);
        $project = Project::factory()->for($organization)->create();
        $task = Task::factory()->for($project)->create(['due_date' => '2027-01-04']);
        $url = "/orgs/{$organization->id}/projects/{$project->id}/tasks/{$task->id}";

        $this->actingAs($user)->get($url)->assertOk()->assertSee('4 Jan 2027');

        $this->put('/user/profile-information', ['name' => $user->name, 'email' => $user->email, 'timezone' => $user->timezone, 'calendar' => 'ethiopian'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ethiopian', $user->fresh()->calendar);

        $this->actingAs($user->fresh())->get($url)->assertOk()->assertSee('Tahsas 26, 2019 E.C.')->assertDontSee('4 Jan 2027');
        $this->withSession(['locale' => 'am'])->get($url)->assertOk()->assertSee('ታኅሣሥ 26፣', false)->assertSee('2019 ዓ.ም.');
    }

    public function test_only_the_two_calendars_are_accepted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/user/profile-information', ['name' => $user->name, 'email' => $user->email, 'timezone' => 'UTC', 'calendar' => 'lunar'])
            ->assertSessionHasErrorsIn('updateProfileInformation', 'calendar');

        $this->assertSame('gregorian', $user->fresh()->calendar);
    }
}
