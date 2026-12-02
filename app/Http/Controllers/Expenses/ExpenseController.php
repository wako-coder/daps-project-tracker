<?php

namespace App\Http\Controllers\Expenses;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\ExpenseRequest;
use App\Models\AuditEvent;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Collaboration\AttachmentStore;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Entering expenses, and the lists and page that show them.
 *
 * $expense is always looked up through $organization (or through $project
 * where the URL has one), so an id from elsewhere is a 404. Roles are checked
 * by the route middleware; ExpensePolicy adds "your own, and still editable".
 * Every change of status goes through ExpenseWorkflow.
 */
class ExpenseController extends Controller
{
    /** Every expense of the organization. */
    public function index(Request $request, Organization $organization): View|StreamedResponse
    {
        return $this->list($request, $organization, null);
    }

    /** The expenses of one project. */
    public function project(Request $request, Organization $organization, Project $project): View|StreamedResponse
    {
        return $this->list($request, $organization, $project);
    }

    public function show(Organization $organization, Expense $expense): View
    {
        $expense->load(['project', 'task', 'category', 'creator', 'submitter', 'decider', 'corrects', 'attachments.uploader', 'corrections.creator']);
        $expense->task?->setRelation('project', $expense->project);

        return view('expenses.show', [
            'organization' => $organization,
            'project' => $expense->project,
            'expense' => $expense,
            'netSantim' => $expense->amount_santim + (int) $expense->corrections->sum('amount_santim'),
            'history' => AuditEvent::with('actor')
                ->where('subject_type', 'expense')
                ->where('subject_id', $expense->getKey())
                ->latest('created_at')->latest('id')
                ->limit(50)->get(),
            'actions' => self::actionNames(),
        ]);
    }

    public function create(Request $request, Organization $organization, Project $project): View
    {
        $expense = $project->expenses()->make(['spent_on' => now($request->user()->timezone)->toDateString()]);

        // "Add expense" on a task page arrives with ?task=<id>.
        $task = $request->query('task');
        if (is_string($task) && ctype_digit($task) && strlen($task) <= 18 && $project->tasks()->whereKey($task)->exists()) {
            $expense->task_id = (int) $task;
        }

        return $this->form($organization, $project, $expense);
    }

    public function store(ExpenseRequest $request, Organization $organization, Project $project): RedirectResponse
    {
        $expense = $project->expenses()->make($request->attributesForModel());
        $expense->created_by = $request->user()->getKey();

        return $this->saved($organization, $expense, $request, $this->save($request, $expense));
    }

    public function edit(Organization $organization, Project $project, Expense $expense): View
    {
        Gate::authorize('update', $expense);

        return $this->form($organization, $project, $expense);
    }

    public function update(ExpenseRequest $request, Organization $organization, Expense $expense): RedirectResponse
    {
        Gate::authorize('update', $expense);

        $expense->fill($request->attributesForModel());

        return $this->saved($organization, $expense, $request, $this->save($request, $expense));
    }

    /** Delete a draft (or a rejected expense) together with its receipts. */
    public function destroy(Organization $organization, Expense $expense): RedirectResponse
    {
        Gate::authorize('update', $expense);

        DB::transaction(function () use ($organization, $expense) {
            $this->lockEditable($expense);

            AttachmentStore::deleteAllOf($expense);
            $expense->delete();

            Audit::record($organization, 'expense.deleted', $expense, ['amount_santim' => $expense->amount_santim], self::label($expense), $expense->project_id);
        });

        return redirect()->route('expenses.project', [$organization, $expense->project_id])->with('status', __('Expense deleted.'));
    }

    /**
     * Save the expense, its receipt if the form carried one, and submit it if
     * asked to, in one transaction. A submission the workflow refuses (for
     * example: no receipt above the limit) does not undo the rest: the draft
     * stays saved and the refusal is returned to be shown.
     */
    private function save(ExpenseRequest $request, Expense $expense): ?ValidationException
    {
        $receipt = null;
        $refusal = null;

        try {
            DB::transaction(function () use ($request, $expense, &$receipt, &$refusal) {
                $new = ! $expense->exists;

                if (! $new) {
                    // Someone may have submitted it from another tab since the page was opened.
                    $this->lockEditable($expense);
                }

                $changes = $new ? ['amount_santim' => $expense->amount_santim] : Audit::dirty($expense);
                $expense->save();

                if ($new || $changes !== []) {
                    Audit::record($expense->organization_id, $new ? 'expense.created' : 'expense.updated', $expense, $changes, self::label($expense), $expense->project_id);
                }

                if ($request->file('receipt') !== null) {
                    $receipt = AttachmentStore::put($expense, $request->file('receipt'), $request->user());
                }

                if ($request->wantsSubmit()) {
                    try {
                        ExpenseWorkflow::submit($expense, $request->user());
                    } catch (ValidationException $e) {
                        $refusal = $e;
                    }
                }
            });
        } catch (Throwable $e) {
            // The row was rolled back; do not leave its file behind.
            if ($receipt !== null) {
                Storage::disk($receipt->disk)->delete($receipt->path);
            }

            throw $e;
        }

        return $refusal;
    }

    private function saved(Organization $organization, Expense $expense, ExpenseRequest $request, ?ValidationException $refusal): RedirectResponse
    {
        $redirect = redirect()->route('expenses.show', [$organization, $expense]);

        if ($refusal !== null) {
            return $redirect->with('status', __('Expense saved as a draft. It was not submitted.'))->withErrors($refusal->errors());
        }

        return $redirect->with('status', $request->wantsSubmit() ? __('Expense submitted for approval.') : __('Expense saved as a draft.'));
    }

    /** Lock the row and make sure it can still be edited, inside a transaction. */
    private function lockEditable(Expense $expense): void
    {
        $status = Expense::whereKey($expense->getKey())->lockForUpdate()->firstOrFail()->status;

        abort_unless($status->isEditable(), 403);
    }

    private function form(Organization $organization, Project $project, Expense $expense): View
    {
        return view('expenses.form', [
            'organization' => $organization,
            'project' => $project,
            'expense' => $expense,
            'categories' => $organization->budgetCategories()->active()->get(),
            'tasks' => $project->tasks()->orderBy('number')->get()->each->setRelation('project', $project),
        ]);
    }

    private function list(Request $request, Organization $organization, ?Project $project): View|StreamedResponse
    {
        $projects = $project ? collect() : $organization->projects()->orderBy('name')->get(['id', 'name']);
        $categories = $organization->budgetCategories()->get();
        $filters = $this->filters($request, $project ? [] : $projects->modelKeys(), $categories->modelKeys());
        $queue = $filters['status'] === ExpenseStatus::Submitted;

        $query = $this->scope($organization, $project)
            ->when($filters['status'], fn (Builder $q, ExpenseStatus $status) => $q->where('status', $status->value))
            ->when($filters['project'], fn (Builder $q, int $id) => $q->where('project_id', $id))
            ->when($filters['category'], fn (Builder $q, int $id) => $q->where('budget_category_id', $id))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->whereDate('spent_on', '>=', $from))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->whereDate('spent_on', '<=', $to))
            ->when($filters['mine'], fn (Builder $q) => $q->where('created_by', $request->user()->getKey()));

        // Totals of everything the filter matches, not only of the page shown.
        $totals = $query->clone()->toBase()
            ->selectRaw('count(*) as entries, coalesce(sum(amount_santim), 0) as total, coalesce(sum(amount_santim) filter (where status in (?, ?)), 0) as spent', ExpenseStatus::spentValues())
            ->first();

        // The approval queue is worked through oldest first; everything else is newest first.
        $queue
            ? $query->orderBy('submitted_at')->orderBy('id')
            : $query->orderByDesc('spent_on')->orderByDesc('id');

        if ($request->query('export') === 'csv') {
            PlanLimits::for($organization)->ensureAllows('exports', 'export');

            return $this->csv($query, $organization, $project);
        }

        return view('expenses.index', [
            'organization' => $organization,
            'project' => $project,
            'expenses' => $query->with(['project', 'category', 'creator', 'attachments'])->paginate(25)->withQueryString(),
            'entries' => (int) $totals->entries,
            'totalSantim' => (int) $totals->total,
            'spentSantim' => (int) $totals->spent,
            'waiting' => $this->scope($organization, $project)->where('status', ExpenseStatus::Submitted->value)->count(),
            'projects' => $projects,
            'categories' => $categories,
            'filters' => $filters,
            'queue' => $queue,
        ]);
    }

    /** The organization's expenses, or those of one of its projects. */
    private function scope(Organization $organization, ?Project $project): Builder
    {
        return $organization->expenses()->getQuery()
            ->when($project, fn (Builder $q) => $q->where('project_id', $project->getKey()));
    }

    /**
     * The filters from the query string. Anything that is not a known value is
     * ignored rather than refused: these links get bookmarked and shared.
     *
     * @param  list<int>  $projectIds
     * @param  list<int>  $categoryIds
     * @return array{status: ?ExpenseStatus, project: ?int, category: ?int, from: ?string, to: ?string, mine: bool}
     */
    private function filters(Request $request, array $projectIds, array $categoryIds): array
    {
        $status = $request->query('status');

        return [
            'status' => is_string($status) ? ExpenseStatus::tryFrom($status) : null,
            'project' => self::idIn($request->query('project'), $projectIds),
            'category' => self::idIn($request->query('category'), $categoryIds),
            'from' => self::date($request->query('from')),
            'to' => self::date($request->query('to')),
            'mine' => $request->query('mine') === '1',
        ];
    }

    /** @param  list<int>  $known */
    private static function idIn(mixed $value, array $known): ?int
    {
        return is_string($value) && ctype_digit($value) && strlen($value) <= 18 && in_array((int) $value, $known, true) ? (int) $value : null;
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private function csv(Builder $query, Organization $organization, ?Project $project): StreamedResponse
    {
        $name = 'expenses-'.($project ? strtolower($project->code) : $organization->slug).'-'.now()->format('Y-m-d').'.csv';
        $headings = [__('Date'), __('Project'), __('Category'), __('Vendor'), __('Reference'), __('Description'), __('Entered by'), __('Status'), __('Correction of'), __('Amount')];

        // The file is written while the response is sent, after the request's
        // tenant context has been put away: name the organization again.
        return response()->streamDownload(fn () => Tenant::run($organization, function () use ($query, $headings) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headings);

            $query->with(['project', 'category', 'creator'])->chunk(500, function ($expenses) use ($out) {
                foreach ($expenses as $expense) {
                    fputcsv($out, [
                        $expense->spent_on->toDateString(),
                        self::safeCell($expense->project?->name),
                        self::safeCell($expense->category?->name),
                        self::safeCell($expense->vendor),
                        self::safeCell($expense->reference_no),
                        self::safeCell($expense->description),
                        self::safeCell($expense->creator?->name),
                        $expense->status->value,
                        $expense->corrects_id === null ? '' : '#'.$expense->corrects_id,
                        // A plain number, so a spreadsheet can add the column up.
                        ($expense->amount_santim < 0 ? '-' : '').Money::toInput(abs($expense->amount_santim)),
                    ]);
                }
            });

            fclose($out);
        }), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheets run cells that start with = + - @ as formulas; these texts come from users. */
    private static function safeCell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** How an expense is named in the audit log (the same form ExpenseWorkflow uses). */
    private static function label(Expense $expense): string
    {
        return trim(($expense->vendor ?? '').' #'.$expense->getKey());
    }

    /**
     * What each audit entry of an expense is called on its page.
     *
     * @return array<string, string>
     */
    private static function actionNames(): array
    {
        return [
            'expense.created' => __('Entered'),
            'expense.updated' => __('Edited'),
            'expense.submitted' => __('Submitted'),
            'expense.approved' => __('Approved'),
            'expense.rejected' => __('Rejected'),
            'expense.paid' => __('Marked as paid'),
            'expense.corrected' => __('Corrected'),
        ];
    }
}
