<?php

namespace Tests\Feature\Integrations;

use App\Enums\Role;
use App\Jobs\DeliverWebhook;
use App\Jobs\SendTelegramMessage;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Integrations\CalendarFeed;
use App\Support\Integrations\Telegram;
use App\Support\Integrations\Webhooks;
use App\Support\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Telegram, calendar feeds, chat channels and links to cloud files. */
class ConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $almaz;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram' => ['bot_token' => '123:abc', 'bot_username' => 'TrackerBot', 'webhook_secret' => 'hooksecret']]);
        $this->organization = Organization::factory()->create(['name' => 'Gondar Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz']));
        $this->project = Project::factory()->for($this->organization)->create(['code' => 'FHE', 'name' => 'Fasil Hotel']);
    }

    private function telegram(array $message): TestResponse
    {
        return $this->postJson('/api/telegram/hooksecret', ['message' => $message], ['X-Telegram-Bot-Api-Secret-Token' => 'hooksecret']);
    }

    public function test_a_person_links_telegram_with_a_one_time_code_and_gets_notifications_there(): void
    {
        Queue::fake();

        $this->actingAs($this->almaz)->post('/profile/telegram')->assertRedirectContains('https://t.me/TrackerBot?start=');
        $code = $this->almaz->fresh()->telegram_link_code;
        $this->assertSame(32, strlen($code));

        // Telegram delivers "/start <code>" from the person's chat.
        $this->telegram(['chat' => ['id' => 555], 'text' => "/start {$code}"])->assertOk();
        $this->assertSame(555, (int) $this->almaz->fresh()->telegram_chat_id);
        $this->assertNull($this->almaz->fresh()->telegram_link_code, 'a code works once');
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->chatId === 555 && str_contains($job->text, 'Connected'));

        $task = Task::factory()->for($this->project)->create(['title' => 'Pour slab', 'assignee_id' => $this->almaz->id]);
        Notifier::taskAssigned($task->fresh(), $this->owner);
        Queue::assertPushed(SendTelegramMessage::class, fn ($job) => $job->chatId === 555 && str_contains($job->text, 'assigned FHE-1 Pour slab to you') && str_contains($job->text, "/tasks/{$task->id}"));

        // Turned off for one kind of notification in the settings.
        $this->actingAs($this->almaz->fresh())->put('/notifications/preferences', ['preferences' => ['task_assigned' => ['in_app' => 1, 'email' => 1]]])->assertRedirect();
        Queue::fake();
        Notifier::taskAssigned($task->fresh(), $this->owner);
        Queue::assertNotPushed(SendTelegramMessage::class);

        $this->telegram(['chat' => ['id' => 555], 'text' => '/stop'])->assertOk();
        $this->assertNull($this->almaz->fresh()->telegram_chat_id);
    }

    public function test_the_telegram_webhook_needs_its_secret_and_expired_codes_do_not_link(): void
    {
        $this->postJson('/api/telegram/wrong', ['message' => ['chat' => ['id' => 1], 'text' => '/stop']], ['X-Telegram-Bot-Api-Secret-Token' => 'hooksecret'])->assertNotFound();
        $this->postJson('/api/telegram/hooksecret', ['message' => ['chat' => ['id' => 1], 'text' => '/stop']])->assertNotFound();

        $this->almaz->forceFill(['telegram_link_code' => str_repeat('a', 32), 'telegram_link_expires_at' => now()->subMinute()])->save();
        $this->telegram(['chat' => ['id' => 777], 'text' => '/start '.str_repeat('a', 32)])->assertOk();
        $this->assertNull($this->almaz->fresh()->telegram_chat_id);
    }

    public function test_a_blocked_bot_unlinks_the_chat(): void
    {
        $this->almaz->forceFill(['telegram_chat_id' => 555])->save();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 403)]);

        (new SendTelegramMessage(555, 'Hello'))->handle();

        $this->assertNull($this->almaz->fresh()->telegram_chat_id);
        Http::assertSent(fn ($request) => $request['chat_id'] === 555 && $request['text'] === 'Hello');
    }

    public function test_calendar_feeds_list_tasks_and_milestones_and_a_new_link_stops_the_old(): void
    {
        Task::factory()->for($this->project)->create(['title' => 'Pour slab, level 2', 'assignee_id' => $this->almaz->id, 'due_date' => now()->addDays(3)]);
        Task::factory()->for($this->project)->create(['title' => 'Someone else\'s', 'assignee_id' => $this->owner->id, 'due_date' => now()->addDays(3)]);
        $this->project->milestones()->create(['name' => 'Roof done', 'due_date' => now()->addDays(10)]);

        $this->actingAs($this->almaz)->post('/profile/calendar')->assertRedirect();
        $url = CalendarFeed::url($this->almaz->fresh());
        $this->get('/profile')->assertSee($url);

        auth()->logout();
        $ics = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('SUMMARY:FHE-1 Pour slab\, level 2', $ics);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:'.now()->addDays(3)->format('Ymd'), $ics);
        $this->assertStringNotContainsString('Someone else', $ics);

        $this->actingAs($this->almaz)->post('/profile/calendar');
        auth()->logout();
        $this->get($url)->assertNotFound();

        // A project's feed, made by a manager.
        $this->actingAs($this->almaz)->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/calendar")->assertForbidden();
        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/calendar")->assertRedirect();
        $projectUrl = CalendarFeed::url($this->project->fresh());
        auth()->logout();
        $projectIcs = $this->get($projectUrl)->assertOk()->getContent();
        $this->assertStringContainsString('Someone else', $projectIcs);
        $this->assertStringContainsString('SUMMARY:◆ Roof done', $projectIcs);
        $this->get('/calendar/project/'.str_repeat('x', 48).'.ics')->assertNotFound();
    }

    public function test_a_chat_channel_gets_a_readable_message_instead_of_the_signed_payload(): void
    {
        $endpoint = WebhookEndpoint::forceCreate(['organization_id' => $this->organization->id, 'url' => 'https://hooks.slack.com/services/T/B/X', 'secret' => 's', 'events' => ['task.updated'], 'active' => true, 'format' => 'slack']);
        $delivery = WebhookDelivery::forceCreate(['organization_id' => $this->organization->id, 'webhook_endpoint_id' => $endpoint->id, 'event_id' => (string) Str::uuid(), 'event' => 'task.updated', 'status' => 'pending', 'attempts' => 0,
            'payload' => ['event' => 'task.updated', 'organization_id' => $this->organization->id, 'data' => ['label' => 'Pour slab', 'project_id' => $this->project->id, 'changes' => ['status' => ['todo', 'done']]]]]);

        Webhooks::resolveHostsUsing(fn () => ['52.0.0.1']);
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        (new DeliverWebhook($this->organization->id, $delivery->id))->handle();

        Http::assertSent(fn ($request) => $request->data() === ['text' => 'Gondar Builders · task.updated · Pour slab (status: todo → done) '.url("/orgs/{$this->organization->id}/projects/{$this->project->id}")]);
        Webhooks::resolveHostsUsing(null);
    }

    public function test_a_task_can_have_a_link_to_a_cloud_file_but_not_to_any_site(): void
    {
        $task = Task::factory()->for($this->project)->create();
        $base = "/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}/attachments/link";

        $this->actingAs($this->almaz)->post($base, ['url' => 'https://drive.google.com/file/d/abc/view', 'title' => 'Structural drawings'])->assertRedirect();
        $link = Attachment::firstOrFail();
        $this->assertSame(['link', null, 0], [$link->disk, $link->path, $link->size_bytes]);

        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}?tab=files")->assertSee('Structural drawings')->assertSee('Link to Google Drive');
        $this->get("/orgs/{$this->organization->id}/attachments/{$link->id}")->assertRedirect('https://drive.google.com/file/d/abc/view');

        foreach (['http://drive.google.com/x', 'https://evil.example/drive.google.com', 'https://drive.google.com.evil.example/x', 'javascript:alert(1)'] as $bad) {
            $this->post($base, ['url' => $bad])->assertSessionHasErrors('url');
        }
        $this->assertSame(1, Attachment::count());

        $this->delete("/orgs/{$this->organization->id}/attachments/{$link->id}")->assertRedirect();
        $this->assertSame(0, Attachment::count());
    }
}
