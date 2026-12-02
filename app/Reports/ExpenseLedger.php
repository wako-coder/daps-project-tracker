<?php

namespace App\Reports;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Every expense of an organization dated within a range, whatever its status,
 * with optional filters. Shown a page at a time on screen; written row by row
 * to Excel or CSV, so a large ledger does not have to fit in memory.
 */
final class ExpenseLedger
{
    /** The longest range one ledger may cover. */
    public const MAX_DAYS = 366;

    /** @param  array{from: string, to: string, project_id: ?int, category_id: ?int, status: ?string}  $filters */
    private function __construct(public readonly Organization $organization, public readonly array $filters) {}

    /**
     * The rules for a ledger's parameters. The project and the category must
     * be this organization's: an id from elsewhere is a validation error.
     *
     * @return array<string, mixed>
     */
    public static function rules(Organization $organization): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('organization_id', $organization->getKey())],
            'category_id' => ['nullable', 'integer', Rule::exists('budget_categories', 'id')->where('organization_id', $organization->getKey())],
            'status' => ['nullable', Rule::enum(ExpenseStatus::class)],
        ];
    }

    /** Add to a validator made with rules(): the two dates may be at most MAX_DAYS apart. */
    public static function limitRange(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $data = $validator->getData();

            if ($validator->errors()->hasAny(['from', 'to']) || ! is_string($data['from'] ?? null) || ! is_string($data['to'] ?? null)) {
                return;
            }

            if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > self::MAX_DAYS) {
                $validator->errors()->add('to', __('Choose dates at most :days days apart.', ['days' => self::MAX_DAYS]));
            }
        });
    }

    /** @param  array<string, mixed>  $validated  parameters that passed rules() */
    public static function for(Organization $organization, array $validated): self
    {
        return new self($organization, [
            'from' => (string) $validated['from'],
            'to' => (string) $validated['to'],
            'project_id' => filled($validated['project_id'] ?? null) ? (int) $validated['project_id'] : null,
            'category_id' => filled($validated['category_id'] ?? null) ? (int) $validated['category_id'] : null,
            'status' => filled($validated['status'] ?? null) ? (string) $validated['status'] : null,
        ]);
    }

    /** The rows, oldest first. Always through the organization, never by an id alone. */
    public function query(): HasMany
    {
        return $this->filtered()
            ->with(['project', 'category', 'creator', 'decider'])
            ->orderBy('spent_on')->orderBy('id');
    }

    /** @return array{count: int, all: int, spent: int} the number of rows, their total, and the total of approved and paid rows */
    public function totals(): array
    {
        $totals = $this->filtered()->toBase()
            ->selectRaw('count(*) as rows')
            ->selectRaw('coalesce(sum(amount_santim), 0) as total')
            ->selectRaw('coalesce(sum(amount_santim) filter (where status in (?, ?)), 0) as spent', ExpenseStatus::spentValues())
            ->first();

        return ['count' => (int) $totals->rows, 'all' => (int) $totals->total, 'spent' => (int) $totals->spent];
    }

    public function title(): string
    {
        return __('Expense ledger');
    }

    public function fileName(string $extension): string
    {
        return 'expense-ledger-'.$this->filters['from'].'-to-'.$this->filters['to'].'.'.$extension;
    }

    /** Write the whole ledger to a local file, 500 rows at a time. $format is "xlsx" or "csv". */
    public function writeTo(string $path, string $format): void
    {
        $sheet = Sheet::create($path, $format)->name($this->title());

        $sheet->heading([__('Date'), __('Project'), __('Category'), __('Vendor'), __('Reference'), __('Description'), __('Entered by'), __('Approved by'), __('Status'), __('Amount')]);

        foreach ($this->query()->lazy(500) as $expense) {
            $sheet->row(self::cells($expense, $sheet));
        }

        $totals = $this->totals();

        $sheet->row([__('Total of all rows'), '', '', '', '', '', '', '', '', $sheet->money($totals['all'])], bold: true)
            ->row([__('Total spent (approved and paid)'), '', '', '', '', '', '', '', '', $sheet->money($totals['spent'])], bold: true)
            ->close();
    }

    /** Who approved an expense; a rejected one was decided on, but not approved. */
    public static function approver(Expense $expense): ?string
    {
        return $expense->status->countsAsSpent() ? $expense->decider?->name : null;
    }

    /** @return list<mixed> */
    private static function cells(Expense $expense, Sheet $sheet): array
    {
        return [
            $expense->spent_on,
            $expense->project?->name,
            $expense->category?->name,
            $expense->vendor,
            $expense->reference_no,
            ProjectBudgetReport::describe($expense),
            $expense->creator?->name,
            self::approver($expense),
            $expense->status->label(),
            $sheet->money($expense->amount_santim),
        ];
    }

    private function filtered(): HasMany
    {
        $filters = $this->filters;

        return $this->organization->expenses()
            ->whereDate('spent_on', '>=', $filters['from'])
            ->whereDate('spent_on', '<=', $filters['to'])
            ->when($filters['project_id'], fn ($expenses, $id) => $expenses->where('project_id', $id))
            ->when($filters['category_id'], fn ($expenses, $id) => $expenses->where('budget_category_id', $id))
            ->when($filters['status'], fn ($expenses, $status) => $expenses->where('status', $status));
    }
}
