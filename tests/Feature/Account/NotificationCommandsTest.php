<?php

namespace Tests\Feature\Account;

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ActivityEmail;
use App\Notifications\ActivityNotification;
use App\Notifications\DigestEmail;
use App\Support\Notifications\Notifier;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

/** The scheduled work: reminders about due tasks and the morning digest email. */
class NotificationCommandsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Run a command as the scheduler does: with no tenant and no bypass. The
     * test's own set-up and assertions go back to the bypass afterwards.
     */
    private function runCommand(string $command): void
    {
        Tenant::clear();

        try {
            $this->artisan($command)->assertSuccessful();
        } finally {
            Tenant::enableBypass();
        }
    }

    private function stored(User $user, string $event, array $data = []): void
    {
        $user->notify(new ActivityNotification($data + [
            'event' => $event,
            'organization_id' => 1,
            'organization' => 'Entoto Builders',
            'text_key' => ':actor commented on :task',
            'text_params' => ['actor' => 'Sara', 'task' => "The {$event} task"],
            'url' => '/orgs/1/projects/2',
            'actor' => 'Sara',
        ]));
    }

    public function test_both_commands_are_scheduled(): void
    {
        $events = collect(Schedule::events())->mapWithKeys(fn ($event) => [$event->command => $event->expression]);

        $this->assertSame('0 4 * * *', $events->first(fn ($expression, $command) => str_contains($command, 'notifications:due-reminders')));
        $this->assertSame('0 * * * *', $events->first(fn ($expression, $command) => str_contains($command, 'notifications:digest')));
    }

    public function test_due_reminders_reach_the_right_assignees_in_every_organization(): void
    {
        // 12:00 in Addis Ababa on the 10th.
        $this->travelTo('2026-12-10 09:00:00');

        $entoto = Organization::factory()->create(['name' => 'Entoto Builders']);
        $bole = Organization::factory()->create(['name' => 'Bole Works']);
        $almaz = $this->addMember($entoto, User::factory()->create());
        $bekele = $this->addMember($bole, User::factory()->create());
        $left = User::factory()->create();
        $idle = $this->addMember($entoto, User::factory()->create());

        $entotoProject = Project::factory()->for($entoto)->create(['name' => 'Entoto Road']);
        $boleProject = Project::factory()->for($bole)->create(['name' => 'Bole Office']);
        $archived = Project::factory()->for($entoto)->create(['archived_at' => now()]);

        Task::factory()->for($entotoProject)->create(['title' => 'Due tomorrow', 'assignee_id' => $almaz->id, 'due_date' => '2026-12-11']);
        Task::factory()->for($boleProject)->create(['title' => 'Late already', 'assignee_id' => $bekele->id, 'due_date' => '2026-12-01', 'status' => TaskStatus::InProgress]);

        // None of these earn a reminder.
        Task::factory()->for($entotoProject)->create(['title' => 'Finished', 'assignee_id' => $idle->id, 'due_date' => '2026-12-01', 'status' => TaskStatus::Done]);
        Task::factory()->for($entotoProject)->create(['title' => 'Next week', 'assignee_id' => $idle->id, 'due_date' => '2026-12-17']);
        Task::factory()->for($entotoProject)->create(['title' => 'No date', 'assignee_id' => $idle->id]);
        Task::factory()->for($entotoProject)->create(['title' => 'Nobody', 'due_date' => '2026-12-11']);
        Task::factory()->for($entotoProject)->create(['title' => 'Assignee left', 'assignee_id' => $left->id, 'due_date' => '2026-12-11']);
        Task::factory()->for($archived)->create(['title' => 'Archived project', 'assignee_id' => $idle->id, 'due_date' => '2026-12-11']);

        $this->runCommand('notifications:due-reminders');

        $almazData = $almaz->notifications()->sole()->data;
        $this->assertSame('task_due', $almazData['event']);
        $this->assertSame('Entoto Builders', $almazData['organization']);
        $this->assertSame($entoto->id, $almazData['organization_id']);
        $this->assertSame('ENT-1 Due tomorrow is due tomorrow', Notifier::text($almazData));
        $this->assertStringStartsWith("/orgs/{$entoto->id}/projects/{$entotoProject->id}", $almazData['url']);

        $bekeleData = $bekele->notifications()->sole()->data;
        $this->assertSame('Bole Works', $bekeleData['organization']);
        $this->assertSame('BOL-1 Late already is overdue', Notifier::text($bekeleData));

        $this->assertSame(0, $idle->notifications()->count());
        $this->assertSame(0, $left->notifications()->count());

        // A second run the same day adds nothing.
        $this->runCommand('notifications:due-reminders');

        $this->assertSame(1, $almaz->notifications()->count());
        $this->assertSame(1, $bekele->notifications()->count());

        // The next day the task that was due tomorrow is due today: no reminder. The late one is still late.
        $this->travelTo('2026-12-11 09:00:00');
        $this->runCommand('notifications:due-reminders');

        $this->assertSame(1, $almaz->notifications()->count());
        $this->assertSame(2, $bekele->notifications()->count());
    }

    public function test_due_reminders_are_never_emailed_at_once(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $organization = Organization::factory()->create();
        $assignee = $this->addMember($organization, User::factory()->create());
        $muted = $this->addMember($organization, User::factory()->create());
        $muted->notificationPreferences()->create(['event' => 'task_due', 'in_app' => false, 'email' => true]);
        $project = Project::factory()->for($organization)->create();
        Task::factory()->for($project)->create(['assignee_id' => $assignee->id, 'due_date' => '2026-12-11']);
        Task::factory()->for($project)->create(['assignee_id' => $muted->id, 'due_date' => '2026-12-11']);

        Notification::fake();
        $this->runCommand('notifications:due-reminders');

        Notification::assertSentToTimes($assignee, ActivityNotification::class, 1);
        Notification::assertNotSentTo($assignee, ActivityEmail::class);
        Notification::assertNothingSentTo($muted);
    }

    public function test_the_digest_goes_to_people_for_whom_it_is_eight_in_the_morning(): void
    {
        // 08:30 in Addis Ababa, 00:30 in New York, 14:30 in Tokyo.
        $this->travelTo('2026-12-10 05:30:00');

        $addis = User::factory()->create(['timezone' => 'Africa/Addis_Ababa']);
        $newYork = User::factory()->create(['timezone' => 'America/New_York']);
        $tokyo = User::factory()->create(['timezone' => 'Asia/Tokyo']);
        $allRead = User::factory()->create(['timezone' => 'Africa/Addis_Ababa']);
        $emailOff = User::factory()->create(['timezone' => 'Africa/Addis_Ababa']);
        $emailOff->notificationPreferences()->create(['event' => 'task_commented', 'in_app' => true, 'email' => false]);

        $this->stored($addis, 'task_commented');
        $this->stored($addis, 'member_added');
        $this->stored($addis, 'task_due');
        $addis->notificationPreferences()->create(['event' => 'task_due', 'in_app' => true, 'email' => false]);
        $this->stored($addis, 'mentioned');
        $addis->notifications()->where('data->event', 'mentioned')->update(['digested_at' => now()]);
        $this->stored($addis, 'task_assigned');
        $addis->notifications()->where('data->event', 'task_assigned')->update(['read_at' => now()]);

        $this->stored($newYork, 'task_commented');
        $this->stored($tokyo, 'task_commented');
        $this->stored($allRead, 'task_commented');
        $allRead->unreadNotifications()->update(['read_at' => now()]);
        $this->stored($emailOff, 'task_commented');

        Notification::fake();
        $this->runCommand('notifications:digest');

        Notification::assertSentToTimes($addis, DigestEmail::class, 1);
        Notification::assertSentTo($addis, DigestEmail::class, function (DigestEmail $email) {
            $this->assertEqualsCanonicalizing(['task_commented', 'member_added'], array_column($email->items, 'event'));

            return true;
        });
        Notification::assertNothingSentTo($newYork);
        Notification::assertNothingSentTo($tokyo);
        Notification::assertNothingSentTo($allRead);
        Notification::assertNothingSentTo($emailOff);

        $digested = fn (User $user) => $user->notifications()->whereNotNull('digested_at')->get()->map(fn ($notification) => $notification->data['event'])->sort()->values()->all();

        $this->assertSame(['member_added', 'mentioned', 'task_commented'], $digested($addis));
        $this->assertSame([], $digested($newYork));
        $this->assertSame([], $digested($emailOff));
        $this->assertSame(4, $addis->unreadNotifications()->count(), 'The digest does not mark anything as read.');

        // Run again within the hour: nothing is left to send.
        $this->runCommand('notifications:digest');
        Notification::assertSentToTimes($addis, DigestEmail::class, 1);

        // Sixteen hours later it is 08:30 in New York.
        $this->travelTo('2026-12-10 13:30:00');
        $this->runCommand('notifications:digest');

        Notification::assertSentToTimes($newYork, DigestEmail::class, 1);
        Notification::assertSentToTimes($addis, DigestEmail::class, 1);
        Notification::assertNothingSentTo($tokyo);
    }

    public function test_the_digest_email_lists_each_item_in_the_recipients_language(): void
    {
        $this->travelTo('2026-12-10 05:30:00');
        $user = User::factory()->create(['locale' => 'am']);
        $this->stored($user, 'task_commented', ['text_params' => ['actor' => 'Sara', 'task' => 'BOL-1 First']]);
        $this->stored($user, 'member_added', ['text_key' => ':actor added you to :organization', 'text_params' => ['actor' => 'Sara', 'organization' => 'Entoto Builders'], 'url' => '//evil.example']);

        $this->runCommand('notifications:digest');

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        $message = $messages[0]->getOriginalMessage();
        $html = $message->getHtmlBody();

        $this->assertSame($user->email, $message->getTo()[0]->getAddress());
        $this->assertSame('ያልተነበቡ ማሳወቂያዎችዎ (2)', $message->getSubject());
        $this->assertStringContainsString('Sara በBOL-1 First ላይ አስተያየት ሰጥቷል', $html);
        $this->assertStringContainsString('Sara ወደ Entoto Builders አክሎዎታል', $html);
        $this->assertStringContainsString('href="'.url('/orgs/1/projects/2').'"', $html);
        $this->assertStringNotContainsString('evil.example', $html);
        $this->assertSame(0, $user->notifications()->whereNull('digested_at')->count());
    }

    public function test_no_digest_is_sent_when_there_is_nothing_to_list(): void
    {
        $this->travelTo('2026-12-10 05:30:00');
        $user = User::factory()->create();
        $quiet = User::factory()->create();

        $this->stored($user, 'task_commented');
        $user->unreadNotifications()->update(['read_at' => now()]);

        Notification::fake();
        $this->runCommand('notifications:digest');

        Notification::assertNothingSent();
        $this->assertSame(0, $quiet->notifications()->count());
    }
}
