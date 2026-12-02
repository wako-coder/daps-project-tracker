<?php

namespace App\Http\Controllers\Reports;

use App\Enums\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Reports\EarnedValue;
use App\Reports\ExpenseLedger;
use App\Reports\PdfRenderer;
use App\Reports\PortfolioSummary;
use App\Reports\ProjectBudgetReport;
use App\Support\Billing\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The reports. Read-only, so open to every member, viewers included.
 * The numbers come from the classes in App\Reports; this controller only
 * checks the parameters and chooses how to present the result.
 */
class ReportController extends Controller
{
    /** The reports made in the request itself, and the file formats each offers besides the screen. */
    public const FORMATS = ['budget' => ['pdf', 'xlsx'], 'portfolio' => ['pdf', 'xlsx'], 'earned-value' => ['pdf'], 'ledger' => []];

    public function index(Request $request, Organization $organization): View
    {
        return view('reports.index', [
            'organization' => $organization,
            'projects' => $organization->projects()->orderBy('name')->get(['id', 'name', 'code', 'organization_id']),
            'categories' => $organization->budgetCategories()->get(),
            'statuses' => ExpenseStatus::cases(),
            'today' => $this->today($request),
            'exports' => $organization->reportExports()->where('user_id', $request->user()->getKey())->latest('id')->limit(10)->get(),
        ]);
    }

    public function show(Request $request, Organization $organization, string $type): View|Response|BinaryFileResponse|RedirectResponse
    {
        abort_unless(array_key_exists($type, self::FORMATS), 404);

        $rules = ['format' => ['nullable', Rule::in(self::FORMATS[$type])]] + match ($type) {
            'budget' => ['project_id' => $this->projectRule($organization)],
            'earned-value' => ['project_id' => $this->projectRule($organization), 'as_of' => ['nullable', 'date_format:Y-m-d']],
            'portfolio' => ['archived' => ['nullable', 'boolean']],
            'ledger' => ExpenseLedger::rules($organization),
        };

        $validator = Validator::make($request->query(), $rules);

        if ($type === 'ledger') {
            ExpenseLedger::limitRange($validator);
        }

        // A report is opened with a link, so there is no form to go back to: show the problem on the reports page.
        if ($validator->fails()) {
            return redirect()->route('reports.index', $organization)->withErrors($validator)->withInput($request->query());
        }

        $input = $validator->validated();
        $today = $this->today($request);

        if ($type === 'ledger') {
            $ledger = ExpenseLedger::for($organization, $input);

            return view('reports.ledger', [
                'organization' => $organization,
                'ledger' => $ledger,
                'expenses' => $ledger->query()->paginate(50)->withQueryString(),
                'totals' => $ledger->totals(),
            ]);
        }

        $report = match ($type) {
            'budget' => ProjectBudgetReport::build($organization, $organization->projects()->findOrFail($input['project_id']), $today),
            'earned-value' => EarnedValue::build($organization, $organization->projects()->findOrFail($input['project_id']), $input['as_of'] ?? $today, $today),
            'portfolio' => PortfolioSummary::build($organization, (bool) ($input['archived'] ?? false), $today),
        };

        if (($input['format'] ?? null) !== null) {
            PlanLimits::for($organization)->ensureAllows('exports', 'format');
        }

        return match ($input['format'] ?? null) {
            'pdf' => $this->pdf($request, $organization, $type, $report),
            'xlsx' => $this->spreadsheet($report),
            default => view('reports.show', ['organization' => $organization, 'type' => $type, 'report' => $report, 'formats' => self::FORMATS[$type]]),
        };
    }

    private function pdf(Request $request, Organization $organization, string $type, ProjectBudgetReport|PortfolioSummary|EarnedValue $report): Response
    {
        $pdf = PdfRenderer::render('reports.pdf.report', [
            'organization' => $organization,
            'type' => $type,
            'report' => $report,
            'title' => $report->title(),
            'producedOn' => $report->date,
            'producedBy' => $request->user()->name,
            'orientation' => $type === 'portfolio' ? 'landscape' : 'portrait',
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$report->fileName('pdf').'"',
        ]);
    }

    private function spreadsheet(ProjectBudgetReport|PortfolioSummary $report): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        $report->writeTo($path);

        return response()->download($path, $report->fileName('xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** @return list<mixed> */
    private function projectRule(Organization $organization): array
    {
        return ['required', 'integer', Rule::exists('projects', 'id')->where('organization_id', $organization->getKey())];
    }

    /** Today's date on the reader's own calendar. */
    private function today(Request $request): string
    {
        return now($request->user()->timezone ?: config('app.timezone'))->toDateString();
    }
}
