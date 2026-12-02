<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Owner and admins only (see routes/web.php). */
class AuditLogController extends Controller
{
    public function __invoke(Request $request, Organization $organization): View|StreamedResponse
    {
        $filters = $request->validate([
            'actor' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = $organization->auditEvents()->with('actor')
            ->when($filters['actor'] ?? null, fn (Builder $q, $actor) => $q->where('actor_id', $actor))
            ->when($filters['action'] ?? null, fn (Builder $q, $action) => $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], $action).'%'))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('created_at', '<=', $to))
            ->latest('created_at')->latest('id');

        if ($request->query('export') === 'csv') {
            PlanLimits::for($organization)->ensureAllows('audit_export', 'export');

            return $this->csv($query, $organization);
        }

        return view('organizations.audit-log', [
            'organization' => $organization,
            'events' => $query->paginate(25)->withQueryString(),
            'members' => $organization->users()->orderBy('name')->get(),
            'groups' => [
                'organization' => __('Organization'), 'member' => __('Member'), 'invitation' => __('Invitation'),
                'project' => __('Project'), 'milestone' => __('Milestone'), 'task' => __('Task'),
                'comment' => __('Comment'), 'attachment' => __('File'), 'saved_filter' => __('Saved filter'),
                'api_token' => __('Access token'), 'webhook' => __('Webhook'),
                'risk' => __('Risk'), 'automation' => __('Automation'),
            ],
            'filters' => $filters,
        ]);
    }

    private function csv(Builder|HasMany $query, Organization $organization): StreamedResponse
    {
        // The file is written after the request's middleware has finished, when no
        // tenant is set any more, so the export sets it again for itself.
        return response()->streamDownload(fn () => Tenant::run($organization, function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When (UTC)', 'Who', 'Action', 'Subject', 'Details', 'IP address']);

            $query->chunk(500, function ($events) use ($out) {
                foreach ($events as $event) {
                    fputcsv($out, array_map([self::class, 'safeCell'], [
                        $event->created_at->toDateTimeString(),
                        $event->actor?->email ?? 'system',
                        $event->action,
                        $event->subject_label,
                        $event->changes ? json_encode($event->changes, JSON_UNESCAPED_UNICODE) : '',
                        $event->ip,
                    ]));
                }
            });

            fclose($out);
        }), "audit-log-{$organization->slug}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheets run cells that start with = + - @ as formulas; names and emails come from users. */
    private static function safeCell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** Used by the view: a readable one-line summary of an event's details. */
    public static function describe(AuditEvent $event): string
    {
        return collect($event->changes ?? [])->map(function ($value, $field) {
            // Who made the change, when it was not a person in the app.
            if ($field === 'via_automation') {
                return __('made by the automation ":rule"', ['rule' => $value]);
            }

            if ($field === 'via_api_token') {
                return __('made through the API with the token ":token"', ['token' => $value]);
            }

            if (is_array($value) && array_is_list($value) && count($value) === 2) {
                return "{$field}: ".($value[0] ?? '—').' → '.($value[1] ?? '—');
            }

            return "{$field}: ".(is_scalar($value) || $value === null ? ($value ?? '—') : json_encode($value));
        })->implode(' · ');
    }
}
