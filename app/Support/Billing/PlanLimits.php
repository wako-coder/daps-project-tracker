<?php

namespace App\Support\Billing;

use App\Enums\ProjectStatus;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What an organization's plan allows right now.
 *
 * The plan in force is the subscription's plan while it is on trial, paid
 * for, or within the grace period after a paid period ended. At any other
 * time the organization is on Free. Nothing is ever deleted or locked when a
 * plan lapses: existing data stays readable and editable, and only adding
 * beyond the Free limits is refused.
 */
final class PlanLimits
{
    private function __construct(
        private readonly Organization $organization,
        private readonly ?Subscription $subscription,
    ) {}

    public static function for(Organization $organization): self
    {
        return new self($organization, Subscription::where('organization_id', $organization->getKey())->first());
    }

    public function subscription(): ?Subscription
    {
        return $this->subscription;
    }

    /** trial, active, grace (paid period over, still honoured) or free. */
    public function state(): string
    {
        $subscription = $this->subscription;

        if ($subscription === null || $subscription->plan === 'free') {
            return 'free';
        }

        if ($subscription->status === 'trialing' && $subscription->trial_ends_at?->isFuture()) {
            return 'trial';
        }

        if (in_array($subscription->status, ['active', 'past_due'], true) && $subscription->current_period_end !== null) {
            if ($subscription->current_period_end->isFuture()) {
                return 'active';
            }

            if ($subscription->current_period_end->copy()->addDays((int) config('plans.grace_days'))->isFuture()) {
                return 'grace';
            }
        }

        return 'free';
    }

    /** The key of the plan in force. */
    public function plan(): string
    {
        return $this->state() === 'free' ? 'free' : $this->subscription->plan;
    }

    /** @return array<string, mixed> */
    public function limits(): array
    {
        return config('plans.plans.'.$this->plan());
    }

    public function name(): string
    {
        return __($this->limits()['name']);
    }

    /** @return array{members: int, active_projects: int, storage_bytes: int} */
    public function usage(): array
    {
        $id = $this->organization->getKey();

        return [
            // People invited but not yet joined hold a seat too.
            'members' => DB::table('organization_user')->where('organization_id', $id)->count()
                + DB::table('invitations')->where('organization_id', $id)->where('expires_at', '>', now())->count(),
            'active_projects' => DB::table('projects')->where('organization_id', $id)->where('status', '!=', ProjectStatus::Archived->value)->count(),
            'storage_bytes' => (int) DB::table('attachments')->where('organization_id', $id)->sum('size_bytes'),
        ];
    }

    /** The plan features that switch on a part of the product, in the order plans list them. */
    public const FEATURES = ['exports', 'viewers', 'audit_export', 'api', 'templates', 'recurring', 'workload', 'documents', 'intake_forms', 'guests', 'connections', 'goals', 'baselines', 'sso'];

    /** A feature as people know it. */
    public static function featureName(string $feature): string
    {
        return match ($feature) {
            'exports' => __('Report exports'),
            'viewers' => __('Viewer role'),
            'audit_export' => __('Audit log export'),
            'api' => __('API and webhooks'),
            'templates' => __('Project templates'),
            'recurring' => __('Repeating tasks'),
            'workload' => __('Workload view'),
            'documents' => __('Project documents'),
            'intake_forms' => __('Intake forms'),
            'guests' => __('Guests'),
            'connections' => __('Calendar feeds and Telegram'),
            'goals' => __('Goals and portfolio'),
            'baselines' => __('Schedule baselines'),
            'sso' => __('Single sign-on'),
            default => $feature,
        };
    }

    /** The cheapest plan that has the feature, e.g. "Team". */
    public static function cheapestWith(string $feature): ?string
    {
        foreach (config('plans.plans') as $plan) {
            if ($plan[$feature] ?? false) {
                return $plan['name'];
            }
        }

        return null;
    }

    public function allows(string $feature): bool
    {
        return (bool) ($this->limits()[$feature] ?? false);
    }

    public function ensureCanAddMember(): void
    {
        $limit = $this->limits()['members'];

        if ($limit !== null && $this->usage()['members'] >= $limit) {
            $this->refuse('email', __('The :plan plan allows :count members. Upgrade the plan to add more.', ['plan' => $this->name(), 'count' => $limit]));
        }
    }

    public function ensureCanAddProject(): void
    {
        $limit = $this->limits()['active_projects'];

        if ($limit !== null && $this->usage()['active_projects'] >= $limit) {
            $this->refuse('name', __('The :plan plan allows :count active projects. Archive one or upgrade the plan.', ['plan' => $this->name(), 'count' => $limit]));
        }
    }

    public function ensureCanStore(int $bytes): void
    {
        $limit = $this->limits()['storage_mb'] * 1024 * 1024;

        if ($this->usage()['storage_bytes'] + $bytes > $limit) {
            $this->refuse('file', __('This file would take the organization over its :plan plan storage. Upgrade the plan or delete some files.', ['plan' => $this->name()]));
        }
    }

    public function ensureAllows(string $feature, string $field = 'plan'): void
    {
        if (! $this->allows($feature)) {
            $this->refuse($field, match ($feature) {
                'exports' => __('Exporting reports is not part of the :plan plan. Upgrade the plan to use it.', ['plan' => $this->name()]),
                'viewers' => __('The viewer role is not part of the :plan plan. Upgrade the plan to use it.', ['plan' => $this->name()]),
                'audit_export' => __('Exporting the audit log is not part of the :plan plan. Upgrade the plan to use it.', ['plan' => $this->name()]),
                default => __(':feature is not part of the :plan plan. Upgrade the plan to use it.', ['feature' => self::featureName($feature), 'plan' => $this->name()]),
            });
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
