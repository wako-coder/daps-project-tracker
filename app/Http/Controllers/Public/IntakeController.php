<?php

namespace App\Http\Controllers\Public;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\IntakeForm;
use App\Models\IntakeSubmission;
use App\Models\Label;
use App\Models\Organization;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Notifications\Notifier;
use App\Support\Tasks\CustomFields;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The public side of an intake form: anyone with the link fills it in, and a
 * task is created in the form's project. No login.
 *
 * What the public types is stored as plain text and only ever shown escaped.
 * A hidden field catches simple bots, and the route is rate limited per
 * address (see routes/web.php).
 */
class IntakeController extends Controller
{
    public function show(string $token): View
    {
        return $this->inside($token, fn (IntakeForm $form, Collection $fields) => view('intake.public', [
            'form' => $form,
            'organizationName' => $form->project->organization->name,
            'fields' => $fields,
            'sent' => session('intake_sent') === $form->id,
        ]));
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        return $this->inside($token, function (IntakeForm $form, Collection $fields) use ($request, $token) {
            // Bots fill in every field; people never see this one.
            if ($request->filled('website')) {
                return redirect()->route('intake.show', $token)->with('intake_sent', $form->id);
            }

            $data = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:5000'],
                'name' => [$form->ask_contact ? 'required' : 'nullable', 'string', 'max:150'],
                'email' => ['nullable', 'email:rfc', 'max:255'],
                ...CustomFields::rules($fields),
            ], [], CustomFields::attributeNames($fields) + ['title' => __('Subject')]);

            DB::transaction(function () use ($request, $form, $fields, $data) {
                $from = trim(($data['name'] ?? '').(filled($data['email'] ?? null) ? " <{$data['email']}>" : ''));

                $task = $form->project->tasks()->make([
                    'title' => $data['title'],
                    'description' => trim(($data['description'] ?? '').($from !== '' ? "\n\n".__('Sent through the form ":form" by :from', ['form' => $form->title, 'from' => $from]) : '')) ?: null,
                    'status' => TaskStatus::Todo,
                    'priority' => $form->priority,
                    'estimated_cost_santim' => 0,
                    'assignee_id' => $this->memberOrNull($form),
                ]);
                $task->save();

                if ($form->default_label_id && Label::whereKey($form->default_label_id)->exists()) {
                    $task->labels()->syncWithoutDetaching([$form->default_label_id]);
                }

                CustomFields::save($task, (array) ($data['custom'] ?? []), $fields);

                $submission = new IntakeSubmission(['task_id' => $task->id, 'submitter_name' => $data['name'] ?? null, 'submitter_email' => $data['email'] ?? null, 'ip' => $request->ip()]);
                $submission->forceFill(['organization_id' => $form->organization_id, 'intake_form_id' => $form->id])->save();

                Audit::record($form->organization_id, 'intake.submitted', $task, ['form' => $form->title, 'from' => $from ?: null], $task->title, $form->project_id);

                if ($task->assignee_id !== null) {
                    Notifier::taskAssigned($task->setRelation('project', $form->project), null);
                }
            });

            return redirect()->route('intake.show', $token)->with('intake_sent', $form->id);
        });
    }

    /** The form's default assignee, if they are still a member who can work on tasks. */
    private function memberOrNull(IntakeForm $form): ?int
    {
        if ($form->default_assignee_id === null) {
            return null;
        }

        return DB::table('organization_user')->where('organization_id', $form->organization_id)
            ->where('user_id', $form->default_assignee_id)->where('role', '!=', 'viewer')->exists() ? $form->default_assignee_id : null;
    }

    /** Find the open form by its token, then work inside its organization. Anything else is a 404. */
    private function inside(string $token, Closure $callback): mixed
    {
        $found = Tenant::bypass(fn () => IntakeForm::where('token', $token)->where('active', true)->first(['id', 'organization_id']));
        abort_if($found === null, 404);

        $organization = Tenant::bypass(fn () => Organization::find($found->organization_id));
        abort_if($organization === null || $organization->isSuspended(), 404);

        return Tenant::run($organization, function () use ($organization, $found, $callback) {
            // Read inside the organization: its subscription is behind row-level security too.
            abort_unless(PlanLimits::for($organization)->allows('intake_forms'), 404);

            $form = IntakeForm::with('project.organization')->findOrFail($found->id);
            abort_if($form->project === null || $form->project->archived_at !== null, 404);

            $fields = CustomField::forProject($form->project)->whereIn('id', $form->field_ids ?: [0])->get();

            return $callback($form, $fields);
        });
    }
}
