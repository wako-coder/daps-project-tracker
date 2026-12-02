<?php

namespace Tests\Feature\Account;

use App\Enums\Role;
use App\Livewire\NotificationBell;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Support\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** The bell, the notifications page and the preferences form. */
class NotificationPagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $user;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->user = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->other = $this->addMember($this->organization, User::factory()->create(['name' => 'Sara Admin']), Role::Admin);
    }

    /** Store a notification for the user, as the Notifier would. */
    private function notify(User $user, array $data = []): DatabaseNotification
    {
        $notification = new ActivityNotification($data + [
            'event' => 'member_added',
            'organization_id' => $this->organization->id,
            'organization' => 'Entoto Builders',
            'text_key' => ':actor added you to :organization',
            'text_params' => ['actor' => 'Sara Admin', 'organization' => 'Entoto Builders'],
            'url' => "/orgs/{$this->organization->id}",
            'actor' => 'Sara Admin',
        ]);
        $notification->id = (string) Str::uuid();
        $user->notify($notification);

        return $user->notifications()->findOrFail($notification->id);
    }

    private function commented(User $user, string $task): DatabaseNotification
    {
        $this->travel(1)->seconds();

        return $this->notify($user, [
            'event' => 'task_commented',
            'text_key' => ':actor commented on :task',
            'text_params' => ['actor' => 'Sara Admin', 'task' => $task],
        ]);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $id = $this->notify($this->user)->id;

        $this->get('/notifications')->assertRedirect('/login');
        $this->get("/notifications/{$id}/open")->assertRedirect('/login');
        $this->post('/notifications/read-all')->assertRedirect('/login');
        $this->put('/notifications/preferences')->assertRedirect('/login');

        $this->assertNull($this->user->notifications()->sole()->read_at);
    }

    public function test_the_page_lists_only_my_notifications(): void
    {
        $this->commented($this->user, 'BOL-1 Mine');
        $this->commented($this->other, 'BOL-2 Theirs');

        $this->actingAs($this->user)->get('/notifications')
            ->assertOk()
            ->assertSee('Sara Admin commented on BOL-1 Mine')
            ->assertSee('Entoto Builders')
            ->assertSee('New')
            ->assertSee('Mark all as read')
            ->assertSee('Notification settings')
            ->assertDontSee('BOL-2 Theirs');
    }

    public function test_the_page_has_an_empty_state(): void
    {
        $this->actingAs($this->user)->get('/notifications')
            ->assertOk()
            ->assertSee('No notifications yet.')
            ->assertDontSee('Mark all as read');
    }

    public function test_the_page_is_shown_in_amharic_to_an_amharic_reader(): void
    {
        $this->notify($this->user);

        $this->actingAs($this->user)->withSession(['locale' => 'am'])->get('/notifications')
            ->assertOk()
            ->assertSee('Sara Admin ወደ Entoto Builders አክሎዎታል')
            ->assertSee('ማሳወቂያዎች')
            ->assertDontSee('added you to');
    }

    public function test_the_list_is_paginated_newest_first(): void
    {
        foreach (range(1, 27) as $number) {
            $this->commented($this->user, "Task number {$number}.");
        }

        $this->actingAs($this->user)->get('/notifications')
            ->assertOk()
            ->assertSeeInOrder(['Task number 27.', 'Task number 26.', 'Task number 3.'])
            ->assertDontSee('Task number 2.')
            ->assertSee('Page 1 of 2');

        $this->get('/notifications?page=2')->assertOk()->assertSeeInOrder(['Task number 2.', 'Task number 1.']);
    }

    public function test_opening_a_notification_marks_it_read_and_goes_to_what_it_is_about(): void
    {
        $notification = $this->notify($this->user);
        $untouched = $this->commented($this->user, 'BOL-1 Other');

        $this->actingAs($this->user)->get("/notifications/{$notification->id}/open")
            ->assertRedirect("/orgs/{$this->organization->id}");

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertNull($untouched->fresh()->read_at);
    }

    public function test_a_stored_address_outside_this_site_is_never_followed(): void
    {
        $this->actingAs($this->user);

        foreach (['//evil.example', 'https://evil.example', '/\\evil.example', 'evil.example/path', null] as $url) {
            $notification = $this->notify($this->user, ['url' => $url]);

            $this->get("/notifications/{$notification->id}/open")->assertRedirect(route('notifications.index'));
            $this->assertNotNull($notification->fresh()->read_at);
        }
    }

    public function test_someone_elses_notification_cannot_be_opened(): void
    {
        $theirs = $this->notify($this->other);

        $this->actingAs($this->user)->get("/notifications/{$theirs->id}/open")->assertNotFound();
        $this->get('/notifications/00000000-0000-4000-8000-000000000000/open')->assertNotFound();
        $this->get('/notifications/not-a-uuid/open')->assertNotFound();
        $this->get('/notifications/1/open')->assertNotFound();

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_mark_all_as_read_touches_only_my_notifications(): void
    {
        $this->notify($this->user);
        $this->commented($this->user, 'BOL-1 Mine');
        $theirs = $this->notify($this->other);

        $this->actingAs($this->user)->from('/notifications')->post('/notifications/read-all')
            ->assertRedirect('/notifications')
            ->assertSessionHas('status');

        $this->assertSame(0, $this->user->unreadNotifications()->count());
        $this->assertSame(2, $this->user->notifications()->count());
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_preferences_are_saved_per_event_and_channel(): void
    {
        $this->actingAs($this->user)->get('/notifications')
            ->assertOk()
            ->assertSee('name="preferences[task_due][email]"', false)
            ->assertSee('A task is assigned to me');

        $this->from('/notifications')->put('/notifications/preferences', ['preferences' => [
            'task_assigned' => ['in_app' => '1', 'email' => '1'],
            'mentioned' => ['email' => '1'],
            'task_commented' => ['in_app' => '1'],
        ]])->assertRedirect('/notifications')->assertSessionHasNoErrors();

        $saved = $this->user->notificationPreferences()->get()->keyBy('event');

        $this->assertEqualsCanonicalizing(Notifier::EVENTS, $saved->keys()->all());
        $this->assertSame([true, true], [$saved['task_assigned']->in_app, $saved['task_assigned']->email]);
        $this->assertSame([false, true], [$saved['mentioned']->in_app, $saved['mentioned']->email]);
        $this->assertSame([true, false], [$saved['task_commented']->in_app, $saved['task_commented']->email]);
        $this->assertSame([false, false], [$saved['task_due']->in_app, $saved['task_due']->email]);
        $this->assertSame(0, $this->other->notificationPreferences()->count());

        // Saving again changes the same rows, and the form shows what was saved.
        $this->put('/notifications/preferences', ['preferences' => ['task_due' => ['in_app' => '1', 'email' => '1']]])->assertSessionHasNoErrors();

        $this->assertSame(count(Notifier::EVENTS), $this->user->notificationPreferences()->count());
        $this->assertTrue($this->user->notificationPreferences()->where('event', 'task_due')->sole()->email);
        $this->assertFalse($this->user->notificationPreferences()->where('event', 'task_assigned')->sole()->in_app);
    }

    public function test_an_unknown_event_or_a_malformed_form_is_rejected(): void
    {
        $this->actingAs($this->user);

        $this->put('/notifications/preferences', ['preferences' => ['task_assigned' => ['email' => '1'], 'made_up' => ['email' => '1']]])
            ->assertSessionHasErrors('preferences');
        $this->put('/notifications/preferences', ['preferences' => 'everything'])->assertSessionHasErrors('preferences');
        $this->put('/notifications/preferences', ['preferences' => ['task_assigned' => ['email' => 'maybe']]])->assertSessionHasErrors();
        $this->put('/notifications/preferences', ['preferences' => ['task_assigned' => 'yes']])->assertSessionHasErrors();

        $this->assertSame(0, $this->user->notificationPreferences()->count());
    }

    public function test_the_bell_is_on_signed_in_pages_and_not_on_guest_pages(): void
    {
        $this->get('/login')->assertOk()->assertDontSeeLivewire(NotificationBell::class);

        $this->notify($this->user);

        $this->actingAs($this->user)->get("/orgs/{$this->organization->id}")
            ->assertOk()
            ->assertSeeLivewire(NotificationBell::class)
            ->assertSee('Notifications (1 unread)')
            ->assertSee('wire:poll.60s', false);
    }

    public function test_the_bell_counts_unread_notifications_and_lists_the_newest_eight(): void
    {
        foreach (range(1, 10) as $number) {
            $this->commented($this->user, "Task number {$number}.");
        }
        $this->user->notifications()->where('data->text_params->task', 'Task number 10.')->update(['read_at' => now()]);
        $this->commented($this->other, 'Not mine.');

        Livewire::actingAs($this->user)->test(NotificationBell::class)
            ->assertViewHas('unread', 9)
            ->assertViewHas('notifications', fn ($notifications) => $notifications->count() === 8)
            ->assertSee('Notifications (9 unread)')
            ->assertSeeInOrder(['Task number 10.', 'Task number 9.', 'Task number 3.'])
            ->assertSee('Entoto Builders')
            ->assertSee('Mark all as read')
            ->assertSee('See all notifications')
            ->assertDontSee('Task number 2.')
            ->assertDontSee('Not mine.');
    }

    public function test_the_bell_marks_all_as_read_for_me_only(): void
    {
        $this->notify($this->user);
        $this->commented($this->user, 'BOL-1 Mine');
        $theirs = $this->notify($this->other);

        Livewire::actingAs($this->user)->test(NotificationBell::class)
            ->assertViewHas('unread', 2)
            ->call('markAllRead')
            ->assertViewHas('unread', 0)
            ->assertDontSee('Mark all as read')
            ->assertDontSee('unread)')
            ->assertSee('BOL-1 Mine');

        $this->assertSame(0, $this->user->unreadNotifications()->count());
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_the_bell_has_an_empty_state(): void
    {
        Livewire::actingAs($this->user)->test(NotificationBell::class)
            ->assertViewHas('unread', 0)
            ->assertSee('No notifications yet.');
    }

    public function test_adding_an_existing_user_as_a_member_notifies_them(): void
    {
        $newcomer = User::factory()->create();

        $this->actingAs($this->other)->post("/orgs/{$this->organization->id}/members", ['email' => $newcomer->email, 'role' => 'member'])
            ->assertSessionHasNoErrors();

        $data = $newcomer->notifications()->sole()->data;

        $this->assertSame('member_added', $data['event']);
        $this->assertSame("/orgs/{$this->organization->id}", $data['url']);
        $this->assertSame('Sara Admin added you to Entoto Builders', Notifier::text($data));
        $this->assertSame(0, $this->other->notifications()->count());

        $this->actingAs($newcomer)->get('/notifications')->assertOk()->assertSee('Sara Admin added you to Entoto Builders');
    }
}
