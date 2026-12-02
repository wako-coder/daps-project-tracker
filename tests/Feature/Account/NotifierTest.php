<?php

namespace Tests\Feature\Account;

use App\Enums\Role;
use App\Models\Comment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ActivityEmail;
use App\Notifications\ActivityNotification;
use App\Support\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Who is told about what, and by which channel. */
class NotifierTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private User $actor;

    private User $assignee;

    private User $creator;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->actor = $this->addMember($this->organization, User::factory()->create(['name' => 'Abebe Actor']), Role::Admin);
        $this->assignee = $this->addMember($this->organization, User::factory()->create());
        $this->creator = $this->addMember($this->organization, User::factory()->create());
        $this->outsider = User::factory()->create();
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office']);
    }

    private function task(array $attributes = []): Task
    {
        return Task::factory()->for($this->project)->create($attributes + [
            'title' => 'Pour the foundation',
            'assignee_id' => $this->assignee->id,
            'created_by' => $this->creator->id,
        ]);
    }

    private function comment(Task $task): Comment
    {
        return Comment::factory()->for($task)->create(['user_id' => $this->actor->id]);
    }

    private function assertNotified(User $user, string $event, int $times = 1): void
    {
        Notification::assertSentToTimes($user, ActivityNotification::class, $times);
        Notification::assertSentTo($user, ActivityNotification::class, fn (ActivityNotification $notification) => $notification->data['event'] === $event);
    }

    public function test_assigning_a_task_notifies_the_assignee_in_the_app_and_by_email(): void
    {
        Notification::fake();

        Notifier::taskAssigned($this->task(), $this->actor);

        $this->assertNotified($this->assignee, 'task_assigned');
        Notification::assertSentToTimes($this->assignee, ActivityEmail::class, 1);
        Notification::assertNothingSentTo($this->actor);
        Notification::assertNothingSentTo($this->creator);
    }

    public function test_nobody_is_notified_about_their_own_action(): void
    {
        Notification::fake();
        $task = $this->task(['assignee_id' => $this->actor->id, 'created_by' => $this->actor->id]);

        Notifier::taskAssigned($task, $this->actor);
        Notifier::commentAdded($this->comment($task), $this->actor, [$this->actor]);
        Notifier::memberAdded($this->actor, $this->organization, $this->actor);

        Notification::assertNothingSent();
    }

    public function test_someone_who_is_not_a_member_is_never_notified(): void
    {
        Notification::fake();
        $task = $this->task(['assignee_id' => $this->outsider->id, 'created_by' => $this->outsider->id]);

        Notifier::taskAssigned($task, $this->actor);
        Notifier::commentAdded($this->comment($task), $this->actor, [$this->outsider]);
        Notifier::memberAdded($this->outsider, $this->organization, $this->actor);

        Notification::assertNothingSent();
    }

    public function test_a_member_who_was_removed_is_no_longer_notified(): void
    {
        Notification::fake();
        $task = $this->task();
        $this->organization->users()->detach($this->assignee);

        Notifier::taskAssigned($task, $this->actor);
        Notifier::commentAdded($this->comment($task), $this->actor, [$this->assignee]);

        Notification::assertNothingSentTo($this->assignee);
        $this->assertNotified($this->creator, 'task_commented');
    }

    public function test_an_unassigned_task_notifies_nobody(): void
    {
        Notification::fake();

        Notifier::taskAssigned($this->task(['assignee_id' => null]), $this->actor);

        Notification::assertNothingSent();
    }

    public function test_a_comment_notifies_the_people_mentioned_and_the_assignee_and_creator(): void
    {
        Notification::fake();
        $mentioned = $this->addMember($this->organization, User::factory()->create());

        Notifier::commentAdded($this->comment($this->task()), $this->actor, [$mentioned]);

        $this->assertNotified($mentioned, 'mentioned');
        $this->assertNotified($this->assignee, 'task_commented');
        $this->assertNotified($this->creator, 'task_commented');
        Notification::assertNothingSentTo($this->actor);

        // Only the mention is emailed as it happens; the rest wait for the digest.
        Notification::assertSentToTimes($mentioned, ActivityEmail::class, 1);
        Notification::assertNotSentTo($this->assignee, ActivityEmail::class);
        Notification::assertNotSentTo($this->creator, ActivityEmail::class);
    }

    public function test_someone_mentioned_who_is_also_the_assignee_gets_one_notification(): void
    {
        Notification::fake();
        $task = $this->task(['created_by' => $this->assignee->id]);

        // Named twice in the comment, and both assignee and creator of the task.
        Notifier::commentAdded($this->comment($task), $this->actor, [$this->assignee, $this->assignee]);

        $this->assertNotified($this->assignee, 'mentioned');
        Notification::assertSentToTimes($this->assignee, ActivityEmail::class, 1);
    }

    public function test_the_same_person_as_assignee_and_creator_gets_one_comment_notification(): void
    {
        Notification::fake();

        Notifier::commentAdded($this->comment($this->task(['created_by' => $this->assignee->id])), $this->actor);

        $this->assertNotified($this->assignee, 'task_commented');
    }

    public function test_a_new_member_is_notified_in_the_app_only(): void
    {
        Notification::fake();

        Notifier::memberAdded($this->assignee, $this->organization, $this->actor);

        $this->assertNotified($this->assignee, 'member_added');
        Notification::assertNotSentTo($this->assignee, ActivityEmail::class);
        Notification::assertNothingSentTo($this->actor);
    }

    public function test_preferences_switch_each_channel_off_on_its_own(): void
    {
        Notification::fake();
        $noApp = $this->addMember($this->organization, User::factory()->create());
        $noEmail = $this->addMember($this->organization, User::factory()->create());
        $nothing = $this->addMember($this->organization, User::factory()->create());
        $otherEventOff = $this->addMember($this->organization, User::factory()->create());

        $noApp->notificationPreferences()->create(['event' => 'task_assigned', 'in_app' => false, 'email' => true]);
        $noEmail->notificationPreferences()->create(['event' => 'task_assigned', 'in_app' => true, 'email' => false]);
        $nothing->notificationPreferences()->create(['event' => 'task_assigned', 'in_app' => false, 'email' => false]);
        $otherEventOff->notificationPreferences()->create(['event' => 'mentioned', 'in_app' => false, 'email' => false]);

        foreach ([$noApp, $noEmail, $nothing, $otherEventOff] as $user) {
            Notifier::taskAssigned($this->task(['assignee_id' => $user->id]), $this->actor);
        }

        Notification::assertNotSentTo($noApp, ActivityNotification::class);
        Notification::assertSentToTimes($noApp, ActivityEmail::class, 1);

        Notification::assertSentToTimes($noEmail, ActivityNotification::class, 1);
        Notification::assertNotSentTo($noEmail, ActivityEmail::class);

        Notification::assertNothingSentTo($nothing);

        Notification::assertSentToTimes($otherEventOff, ActivityNotification::class, 1);
        Notification::assertSentToTimes($otherEventOff, ActivityEmail::class, 1);
    }

    public function test_the_stored_notification_has_what_is_needed_to_show_it_later(): void
    {
        $task = $this->task();

        Notifier::taskAssigned($task, $this->actor);

        $data = $this->assignee->notifications()->sole()->data;

        foreach (['event', 'organization_id', 'organization', 'text_key', 'text_params', 'url', 'actor'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $this->assertSame('task_assigned', $data['event']);
        $this->assertSame($this->organization->id, $data['organization_id']);
        $this->assertSame('Entoto Builders', $data['organization']);
        $this->assertSame('Abebe Actor', $data['actor']);
        $this->assertStringStartsWith("/orgs/{$this->organization->id}/projects/{$this->project->id}", $data['url']);
        $this->assertEquals(['actor' => 'Abebe Actor', 'task' => 'BOL-1 Pour the foundation'], $data['text_params']);
    }

    public function test_the_text_is_shown_in_the_readers_language(): void
    {
        $task = $this->task();
        Notifier::taskAssigned($task, $this->actor);
        Notifier::commentAdded($this->comment($task), $this->actor, [$this->assignee]);
        Notifier::commentAdded($this->comment($task), $this->actor);
        Notifier::memberAdded($this->assignee, $this->organization, $this->actor);

        $data = $this->assignee->notifications()->get()->keyBy(fn ($notification) => $notification->data['event'])->map->data;

        $this->assertSame('Abebe Actor assigned BOL-1 Pour the foundation to you', __($data['task_assigned']['text_key'], $data['task_assigned']['text_params']));
        $this->assertSame('Abebe Actor assigned BOL-1 Pour the foundation to you', Notifier::text($data['task_assigned']));
        $this->assertSame('Abebe Actor mentioned you in a comment on BOL-1 Pour the foundation', Notifier::text($data['mentioned']));
        $this->assertSame('Abebe Actor commented on BOL-1 Pour the foundation', Notifier::text($data['task_commented']));
        $this->assertSame('Abebe Actor added you to Entoto Builders', Notifier::text($data['member_added']));

        app()->setLocale('am');

        $this->assertSame('Abebe Actor BOL-1 Pour the foundation ለእርስዎ መድቧል', __($data['task_assigned']['text_key'], $data['task_assigned']['text_params']));
        $this->assertSame('Abebe Actor BOL-1 Pour the foundation ለእርስዎ መድቧል', Notifier::text($data['task_assigned']));
        $this->assertSame('Abebe Actor ወደ Entoto Builders አክሎዎታል', Notifier::text($data['member_added']));

        foreach ($data as $item) {
            $this->assertNotSame($item['text_key'], Notifier::text($item), 'Every text has an Amharic translation.');
        }
    }

    public function test_the_in_app_notification_is_stored_at_once_and_the_email_is_queued(): void
    {
        Queue::fake();

        Notifier::taskAssigned($this->task(), $this->actor);

        $this->assertSame(1, $this->assignee->notifications()->count());
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job) => $job->notification instanceof ActivityEmail);
    }

    public function test_what_was_emailed_at_once_is_kept_out_of_the_digest(): void
    {
        $task = $this->task();
        $this->creator->notificationPreferences()->create(['event' => 'task_assigned', 'in_app' => true, 'email' => false]);

        Notifier::taskAssigned($task, $this->actor);
        Notifier::taskAssigned($this->task(['assignee_id' => $this->creator->id]), $this->actor);
        Notifier::memberAdded($this->assignee, $this->organization, $this->actor);

        $digested = fn (User $user, string $event) => $user->notifications()->where('data->event', $event)->sole()->digested_at;

        $this->assertNotNull($digested($this->assignee, 'task_assigned'));
        $this->assertNull($digested($this->creator, 'task_assigned'), 'Not emailed, so not marked as emailed.');
        $this->assertNull($digested($this->assignee, 'member_added'));
    }

    public function test_the_email_is_written_in_the_recipients_language_with_a_full_link(): void
    {
        $this->assignee->forceFill(['locale' => 'am'])->save();
        $task = $this->task();

        Notifier::taskAssigned($task, $this->actor);
        Notifier::taskAssigned($this->task(['assignee_id' => $this->creator->id]), $this->actor);

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);

        $amharic = $messages[0]->getOriginalMessage();
        $this->assertSame($this->assignee->email, $amharic->getTo()[0]->getAddress());
        $this->assertSame('Abebe Actor BOL-1 Pour the foundation ለእርስዎ መድቧል', $amharic->getSubject());
        $this->assertStringContainsString('lang="am"', $amharic->getHtmlBody());
        $this->assertStringContainsString('href="'.url("/orgs/{$this->organization->id}/projects/{$this->project->id}"), $amharic->getHtmlBody());
        $this->assertStringContainsString('Entoto Builders', $amharic->getHtmlBody());

        $english = $messages[1]->getOriginalMessage();
        $this->assertSame('Abebe Actor assigned BOL-2 Pour the foundation to you', $english->getSubject());
        $this->assertStringContainsString('Open in Project Tracker', $english->getHtmlBody());

        $this->assertSame('en', app()->getLocale(), 'Sending in another language does not change the current one.');
    }

    public function test_only_paths_on_this_site_count_as_safe(): void
    {
        $this->assertSame('/orgs/1/projects/2?tab=a#c', Notifier::safePath('/orgs/1/projects/2?tab=a#c'));

        foreach (['//evil.example', '/\\evil.example', 'https://evil.example', 'evil.example', 'javascript:alert(1)', '', null, ['/x'], "/ok\n//evil.example", '/a\\b'] as $bad) {
            $this->assertNull(Notifier::safePath($bad));
        }
    }
}
