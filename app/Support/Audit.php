<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Support\Integrations\Webhooks;
use App\Support\Tasks\Automations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes the audit log. Call it in the same database transaction as the
 * change it describes, so the two are saved together or not at all.
 */
final class Audit
{
    /** Never stored, whatever a caller passes in. */
    private const SECRET = ['password', 'remember_token', 'token_hash', 'two_factor_secret', 'two_factor_recovery_codes'];

    private static bool $paused = false;

    /**
     * Run a bulk change without an entry per row; the caller records one
     * entry for the whole (e.g. an import of 5,000 tasks).
     */
    public static function summarized(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    /**
     * @param  string  $action  "thing.what_happened", e.g. "member.role_changed"
     * @param  array<string, mixed>  $changes  what changed: ['field' => [old, new]] or plain details
     */
    public static function record(Organization|int $organization, string $action, ?Model $subject = null, array $changes = [], ?string $label = null, ?int $projectId = null): AuditEvent
    {
        if (self::$paused) {
            return new AuditEvent;
        }

        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        // A change made through the public API is credited to the token that made it.
        if ($token = $request?->attributes->get('api_token')) {
            $changes['via_api_token'] = $token->name;
        }

        // A change made by an automation is credited to the rule.
        if ($rule = Automations::running()) {
            $changes['via_automation'] = $rule->describe();
        }

        $event = AuditEvent::create([
            'organization_id' => $organization instanceof Organization ? $organization->getKey() : $organization,
            'actor_id' => $request?->user()?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label === null ? null : Str::limit($label, 250, ''),
            'project_id' => $projectId,
            'changes' => array_diff_key($changes, array_flip(self::SECRET)) ?: null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);

        // Other systems that asked to be told about this kind of change.
        Webhooks::dispatch($event);

        return $event;
    }

    /**
     * The fields a model is about to change, as ['field' => [old, new]].
     * Call before saving.
     *
     * @return array<string, array{mixed, mixed}>
     */
    public static function dirty(Model $model): array
    {
        $changes = [];

        foreach (array_diff_key($model->getDirty(), array_flip(['updated_at', 'completed_at', 'position', ...self::SECRET])) as $field => $new) {
            $changes[$field] = [$model->getRawOriginal($field), $new];
        }

        return $changes;
    }
}
