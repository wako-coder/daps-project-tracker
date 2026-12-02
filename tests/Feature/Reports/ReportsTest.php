<?php

namespace Tests\Feature\Reports;

use App\Enums\ExpenseStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Reports\EarnedValue;
use App\Reports\ExpenseLedger;
use App\Reports\PdfRenderer;
use App\Reports\PortfolioSummary;
use App\Reports\ProjectBudgetReport;
use App\Reports\Sheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\PreparesReportData;
use Tests\TestCase;

/** The four reports: their numbers, their screens and the files made in the request. See PreparesReportData for the data. */
class ReportsTest extends TestCase
{
    use PreparesReportData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareReportData();
    }

    // ---- The reports page ----

    public function test_every_member_sees_the_reports_page_with_the_four_reports(): void
    {
        foreach ([$this->owner, $this->member, $this->viewer] as $user) {
            $this->actingAs($user)->get(route('reports.index', $this->organization))
                ->assertOk()
                ->assertSee('Project budget report')
                ->assertSee('Portfolio summary')
                ->assertSee('Expense ledger')
                ->assertSee('Earned value report')
                ->assertSee('Your recent exports')
                ->assertSee('Bole Office')
                ->assertDontSee('Secret Rival');
        }
    }

    public function test_someone_from_another_organization_gets_404_on_every_report(): void
    {
        $this->actingAs($this->rivalAdmin);

        $this->get(route('reports.index', $this->organization))->assertNotFound();
        $this->get($this->reportUrl('budget', ['project_id' => $this->project->id]))->assertNotFound();
        $this->get($this->reportUrl('budget', ['project_id' => $this->project->id, 'format' => 'pdf']))->assertNotFound();
        $this->get($this->reportUrl('portfolio', ['format' => 'xlsx']))->assertNotFound();
        $this->get($this->reportUrl('ledger', ['from' => '2026-03-01', 'to' => '2026-03-31']))->assertNotFound();
        $this->get($this->reportUrl('earned-value', ['project_id' => $this->project->id]))->assertNotFound();
        $this->post(route('reports.exports.store', $this->organization), ['format' => 'csv', 'from' => '2026-03-01', 'to' => '2026-03-31'])->assertNotFound();

        $this->assertSame(0, $this->organization->reportExports()->count());
    }

    public function test_an_unknown_report_or_format_is_refused(): void
    {
        $this->actingAs($this->owner);

        $this->get("/orgs/{$this->organization->id}/reports/payroll")->assertNotFound();
        $this->get($this->reportUrl('budget', ['project_id' => $this->project->id, 'format' => 'docx']))->assertSessionHasErrors('format');
        // Earned value has no Excel version, and the ledger's files are made in the background.
        $this->get($this->reportUrl('earned-value', ['project_id' => $this->project->id, 'format' => 'xlsx']))->assertSessionHasErrors('format');
        $this->get($this->reportUrl('ledger', ['from' => '2026-03-01', 'to' => '2026-03-31', 'format' => 'xlsx']))->assertSessionHasErrors('format');
    }

    // ---- Project budget report ----

    public function test_the_project_budget_report_has_the_exact_figures(): void
    {
        $report = ProjectBudgetReport::build($this->organization, $this->project, '2026-03-20');

        $this->assertSame(550_000_50, $report->figures->budget);
        $this->assertSame(180_500_25, $report->figures->actual);
        $this->assertSame(10_000_00, $report->figures->pending);
        $this->assertSame(369_500_25, $report->figures->remaining());
        $this->assertSame(215_000_01, $report->figures->planned);
        $this->assertSame(275_500_26, $report->figures->forecast());
        $this->assertSame(32, $report->figures->percentUsed());
        $this->assertSame(2, $report->revision());

        // Baseline (revision 1) against the current budget (revision 2).
        $this->assertSame([
            ['category' => 'Labour', 'baseline' => 0, 'budget' => 300_000_00, 'actual' => 100_000_00, 'pending' => 0, 'remaining' => 200_000_00],
            ['category' => 'Materials', 'baseline' => 0, 'budget' => 250_000_50, 'actual' => 80_500_25, 'pending' => 10_000_00, 'remaining' => 169_500_25],
            ['category' => 'Other', 'baseline' => 500_000_00, 'budget' => 0, 'actual' => 0, 'pending' => 0, 'remaining' => 0],
        ], $report->categories);
        $this->assertSame(500_000_00, $report->baselineTotal);

        // Approved, paid and the correction; not the submitted, rejected or draft ones.
        $this->assertSame([120_000_00, 80_500_25, -20_000_00], $report->expenses->pluck('amount_santim')->all());
        $this->assertSame($report->figures->actual, $report->expensesTotal);
        $this->assertSame('budget-report-BOR-2026-03-20.pdf', $report->fileName('pdf'));
    }

    public function test_the_project_budget_report_screen_shows_the_figures_to_every_role(): void
    {
        foreach ([$this->owner, $this->member, $this->viewer] as $user) {
            $this->actingAs($user)->get($this->reportUrl('budget', ['project_id' => $this->project->id]))
                ->assertOk()
                ->assertSee('Bole Office')
                ->assertSee('BOR')
                ->assertSee('Addis Bank')
                ->assertSee('Abebe Owner')
                ->assertSee('ETB 550,000.50')
                ->assertSee('ETB 180,500.25')
                ->assertSee('ETB 369,500.25')
                ->assertSee('ETB 275,500.26')
                ->assertSee('32%')
                ->assertSee('ETB 500,000.00')
                ->assertSee('ደረጃ ሲሚንቶ')
                ->assertSee('-ETB 20,000.00')
                ->assertSee('Correction of expense #'.$this->expenseA->id)
                ->assertSee('Invoice overstated')
                ->assertSee('Prepared by')
                ->assertSee('Download PDF')
                ->assertDontSee('Waiting Vendor')
                ->assertDontSee('Rejected Vendor')
                ->assertDontSee('Draft Vendor')
                ->assertDontSee('Arada Vendor')
                ->assertDontSee('Secret Rival');
        }
    }

    public function test_the_project_budget_report_is_downloaded_as_a_pdf_with_the_ethiopic_font(): void
    {
        $response = $this->actingAs($this->viewer)->get($this->reportUrl('budget', ['project_id' => $this->project->id, 'format' => 'pdf']));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="budget-report-BOR-2026-03-20.pdf"');

        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(8_000, strlen($pdf));
        // A vendor's name is in Amharic, so the Ethiopic font must be embedded (as a subset).
        $this->assertMatchesRegularExpression('#/FontName /[A-Z]+\+NotoSansEthiopic-Regular#', $pdf);
        $this->assertStringContainsString('/FontFile2', $pdf);
    }

    public function test_a_pdf_in_amharic_is_made_and_embeds_the_ethiopic_font(): void
    {
        $response = $this->actingAs($this->owner)->withSession(['locale' => 'am'])
            ->get($this->reportUrl('portfolio', ['format' => 'pdf']));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="portfolio-summary-2026-03-20.pdf"');

        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(8_000, strlen($pdf));
        $this->assertStringContainsString('NotoSansEthiopic-Regular', $pdf);
        // Headings are bold, and in Amharic.
        $this->assertStringContainsString('NotoSansEthiopic-Bold', $pdf);
    }

    public function test_the_pdf_font_files_are_real_fonts_with_their_licence(): void
    {
        foreach (['NotoSans-Regular.ttf', 'NotoSans-Bold.ttf', 'NotoSansEthiopic-Regular.ttf', 'NotoSansEthiopic-Bold.ttf'] as $file) {
            $path = resource_path('fonts/'.$file);

            $this->assertFileExists($path);
            $this->assertGreaterThan(100_000, filesize($path));
            $this->assertSame("\x00\x01\x00\x00", file_get_contents($path, length: 4), "{$file} is not a TrueType font");
        }

        foreach (['OFL-NotoSans.txt', 'OFL-NotoSansEthiopic.txt'] as $licence) {
            $this->assertStringContainsString('SIL Open Font License', file_get_contents(resource_path('fonts/'.$licence)));
        }

        $this->assertSame('Noto Sans Ethiopic', PdfRenderer::FONT_FAMILY);
    }

    public function test_the_project_budget_report_is_downloaded_as_excel_with_numeric_amounts(): void
    {
        $response = $this->actingAs($this->member)->get($this->reportUrl('budget', ['project_id' => $this->project->id, 'format' => 'xlsx']));

        $response->assertOk()->assertDownload('budget-report-BOR-2026-03-20.xlsx');

        $sheets = $this->readXlsx($response->getFile()->getPathname());
        $this->assertSame(['Summary', 'By category', 'Expenses'], array_keys($sheets));

        $summary = $sheets['Summary'];
        $this->assertSame('Bole Office', $this->rowStarting($summary, 'Project')[1]);
        $this->assertSame('BOR', $this->rowStarting($summary, 'Code')[1]);
        $this->assertSame(2, $this->rowStarting($summary, 'Budget revision')[1]);
        $this->assertSame(550000.5, $this->rowStarting($summary, 'Budget')[1]);
        $this->assertSame(180500.25, $this->rowStarting($summary, 'Spent')[1]);
        $this->assertSame(369500.25, $this->rowStarting($summary, 'Remaining')[1]);
        $this->assertSame(275500.26, $this->rowStarting($summary, 'Forecast')[1]);
        $this->assertSame(32, $this->rowStarting($summary, 'Percent used')[1]);

        $this->assertEquals(['Labour', 0, 300000, 100000, 0, 200000], $this->rowStarting($sheets['By category'], 'Labour'));
        $this->assertEquals(['Other', 500000, 0, 0, 0, 0], $this->rowStarting($sheets['By category'], 'Other'));
        $this->assertEquals(['Total', 500000, 550000.5, 180500.25, 10000, 369500.25], $this->rowStarting($sheets['By category'], 'Total'));

        $expenses = $sheets['Expenses'];
        $this->assertCount(5, $expenses); // titles, three expenses, the total

        // A vendor name that looks like a formula is written as plain text.
        $this->assertSame(['2026-03-05', 'Labour', '\'=HYPERLINK("http://evil.example")', 'INV-1', 'Site labour', 'Abebe Owner'], array_slice($expenses[1], 0, 6));
        $this->assertSame('ደረጃ ሲሚንቶ', $expenses[2][2]);

        // Amounts are numbers, never text, so they can be summed; a correction is negative.
        foreach ([1, 2, 3, 4] as $row) {
            $this->assertTrue(is_int($expenses[$row][6]) || is_float($expenses[$row][6]), 'An amount was written as text');
        }
        $this->assertEquals(120000, $expenses[1][6]);
        $this->assertSame(80500.25, $expenses[2][6]);
        $this->assertEquals(-20000, $expenses[3][6]);
        $this->assertSame(180500.25, $expenses[4][6]);
        $this->assertEquals($expenses[4][6], $expenses[1][6] + $expenses[2][6] + $expenses[3][6]);
    }

    public function test_a_project_of_another_organization_is_a_validation_error_not_a_report(): void
    {
        $this->actingAs($this->owner);

        foreach (['budget', 'earned-value'] as $type) {
            foreach ([null, 'pdf'] as $format) {
                $this->get($this->reportUrl($type, array_filter(['project_id' => $this->rivalProject->id, 'format' => $format])))
                    ->assertRedirect(route('reports.index', $this->organization))
                    ->assertSessionHasErrors('project_id');
            }
        }

        $this->get($this->reportUrl('budget'))->assertSessionHasErrors('project_id');
        $this->get($this->reportUrl('budget', ['project_id' => 'abc']))->assertSessionHasErrors('project_id');

        // The message reaches the page.
        $this->followingRedirects()->get($this->reportUrl('budget', ['project_id' => $this->rivalProject->id]))
            ->assertOk()->assertSee('The selected project id is invalid.')->assertDontSee('Secret Rival');
    }

    // ---- Portfolio summary ----

    public function test_the_portfolio_summary_has_a_row_per_project_and_exact_totals(): void
    {
        $summary = PortfolioSummary::build($this->organization, false, '2026-03-20');

        $this->assertSame(['ARA', 'BOR'], $summary->rows->pluck('code')->all());
        $this->assertSame(
            ['code' => 'ARA', 'name' => 'Arada Shop', 'status' => 'Active', 'manager' => null, 'budget' => 100_000_00, 'spent' => 150_000_00, 'pending' => 0, 'remaining' => -50_000_00, 'percent' => 150],
            $summary->rows[0],
        );
        $this->assertSame(
            ['code' => 'BOR', 'name' => 'Bole Office', 'status' => 'Active', 'manager' => 'Abebe Owner', 'budget' => 550_000_50, 'spent' => 180_500_25, 'pending' => 10_000_00, 'remaining' => 369_500_25, 'percent' => 32],
            $summary->rows[1],
        );
        // 650,000.50 budget, 330,500.25 spent: floor(33,050,025 * 100 / 65,000,050) = 50.
        $this->assertSame(['budget' => 650_000_50, 'spent' => 330_500_25, 'pending' => 10_000_00, 'remaining' => 319_500_25, 'percent' => 50], $summary->totals);

        $withArchived = PortfolioSummary::build($this->organization, true, '2026-03-20');

        $this->assertSame(['ARA', 'BOR', 'OLD'], $withArchived->rows->pluck('code')->all());
        $this->assertSame(660_000_50, $withArchived->totals['budget']);
        $this->assertSame(329_500_25, $withArchived->totals['remaining']);
    }

    public function test_the_portfolio_summary_screen_leaves_archived_projects_out_unless_asked(): void
    {
        $this->actingAs($this->viewer)->get($this->reportUrl('portfolio'))
            ->assertOk()
            ->assertSee('Arada Shop')
            ->assertSee('Bole Office')
            ->assertSee('-ETB 50,000.00')
            ->assertSee('150%')
            ->assertSee('ETB 650,000.50')
            ->assertSee('ETB 319,500.25')
            ->assertDontSee('Old Depot')
            ->assertDontSee('Secret Rival');

        $this->get($this->reportUrl('portfolio', ['archived' => 1]))
            ->assertOk()->assertSee('Old Depot')->assertSee('ETB 660,000.50')->assertDontSee('Secret Rival');

        $this->get($this->reportUrl('portfolio', ['archived' => 'maybe']))->assertSessionHasErrors('archived');
    }

    public function test_the_portfolio_summary_is_downloaded_as_excel(): void
    {
        $response = $this->actingAs($this->viewer)->get($this->reportUrl('portfolio', ['format' => 'xlsx']));

        $response->assertOk()->assertDownload('portfolio-summary-2026-03-20.xlsx');

        $rows = $this->readXlsx($response->getFile()->getPathname())['Portfolio summary'];

        $this->assertSame(['Code', 'Project', 'Status', 'Manager', 'Budget', 'Spent', 'Waiting for approval', 'Remaining', 'Percent used'], $rows[0]);
        $this->assertEquals(['ARA', 'Arada Shop', 'Active', '', 100000, 150000, 0, -50000, 150], $rows[1]);
        $this->assertEquals(['BOR', 'Bole Office', 'Active', 'Abebe Owner', 550000.5, 180500.25, 10000, 369500.25, 32], $rows[2]);
        $this->assertEquals(['Total', '', '', '', 650000.5, 330500.25, 10000, 319500.25, 50], $rows[3]);
        $this->assertCount(4, $rows);
        $this->assertIsNotString($rows[1][7]);
    }

    // ---- Expense ledger ----

    public function test_the_ledger_lists_every_expense_in_the_range_with_both_totals(): void
    {
        $ledger = fn (array $filters) => ExpenseLedger::for($this->organization, $filters + ['from' => '2026-03-01', 'to' => '2026-03-31']);

        // A, B, C, D, E, the correction and Arada's: 12,000,000 + 8,050,025 + 1,000,000 + 700,000 + 300,000 - 2,000,000 + 15,000,000.
        $this->assertSame(['count' => 7, 'all' => 350_500_25, 'spent' => 330_500_25], $ledger([])->totals());
        $this->assertSame(['count' => 6, 'all' => 200_500_25, 'spent' => 180_500_25], $ledger(['project_id' => $this->project->id])->totals());
        $this->assertSame(['count' => 2, 'all' => 90_500_25, 'spent' => 80_500_25], $ledger(['category_id' => $this->category('Materials')->id])->totals());
        $this->assertSame(['count' => 1, 'all' => 10_000_00, 'spent' => 0], $ledger(['status' => 'submitted'])->totals());
        $this->assertSame(['count' => 1, 'all' => 7_000_00, 'spent' => 0], $ledger(['status' => 'rejected', 'project_id' => $this->project->id])->totals());

        // The dates are inclusive at both ends.
        $some = ExpenseLedger::for($this->organization, ['from' => '2026-03-10', 'to' => '2026-03-12']);
        $this->assertSame(['count' => 2, 'all' => 90_500_25, 'spent' => 80_500_25], $some->totals());
        $this->assertSame(['2026-03-10', '2026-03-12'], $some->query()->get()->map(fn ($expense) => $expense->spent_on->toDateString())->all());

        $this->assertSame(0, ExpenseLedger::for($this->organization, ['from' => '2026-04-01', 'to' => '2026-04-30'])->totals()['count']);
    }

    public function test_the_ledger_screen_shows_the_rows_and_totals(): void
    {
        $this->actingAs($this->viewer)->get($this->reportUrl('ledger', ['from' => '2026-03-01', 'to' => '2026-03-31']))
            ->assertOk()
            ->assertSee('ETB 350,500.25')
            ->assertSee('ETB 330,500.25')
            ->assertSee('Waiting Vendor')
            ->assertSee('Rejected Vendor')
            ->assertSee('Draft Vendor')
            ->assertSee('Arada Vendor')
            ->assertSee('Marta Member')
            ->assertSee('Export to Excel')
            ->assertDontSee('Secret Rival');

        $this->get($this->reportUrl('ledger', ['from' => '2026-03-01', 'to' => '2026-03-31', 'project_id' => $this->arada->id, 'status' => 'approved']))
            ->assertOk()->assertSee('Arada Vendor')->assertDontSee('Waiting Vendor')->assertSee('ETB 150,000.00');
    }

    public function test_the_ledger_screen_is_paginated_by_fifty(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->expense($this->arada, ExpenseStatus::Draft, 'Other', 1_00, '2026-05-10', ['vendor' => "Bulk vendor {$i}"]);
        }

        $this->actingAs($this->owner);
        $query = ['from' => '2026-05-01', 'to' => '2026-05-31'];

        $this->get($this->reportUrl('ledger', $query))->assertOk()->assertSee('Bulk vendor 49')->assertDontSee('Bulk vendor 50');
        $this->get($this->reportUrl('ledger', $query + ['page' => 2]))->assertOk()->assertSee('Bulk vendor 51')->assertDontSee('Bulk vendor 49');
    }

    public function test_the_ledger_needs_both_dates_at_most_366_days_apart(): void
    {
        $this->actingAs($this->owner);

        $this->get($this->reportUrl('ledger'))->assertSessionHasErrors(['from', 'to']);
        $this->get($this->reportUrl('ledger', ['from' => '2026-03-01']))->assertSessionHasErrors('to');
        $this->get($this->reportUrl('ledger', ['from' => 'yesterday', 'to' => '2026-03-31']))->assertSessionHasErrors('from');
        $this->get($this->reportUrl('ledger', ['from' => '2026-03-31', 'to' => '2026-03-01']))->assertSessionHasErrors('to');

        // 366 days apart is allowed, 367 is not.
        $this->get($this->reportUrl('ledger', ['from' => '2025-03-01', 'to' => '2026-03-02']))->assertOk();
        $this->get($this->reportUrl('ledger', ['from' => '2025-03-01', 'to' => '2026-03-03']))
            ->assertRedirect(route('reports.index', $this->organization))->assertSessionHasErrors('to');

        $this->followingRedirects()->get($this->reportUrl('ledger', ['from' => '2025-03-01', 'to' => '2026-03-03']))
            ->assertOk()->assertSee('Choose dates at most 366 days apart.');
    }

    public function test_the_ledger_refuses_a_project_category_or_status_that_is_not_this_organizations(): void
    {
        $this->actingAs($this->owner);
        $dates = ['from' => '2026-03-01', 'to' => '2026-03-31'];

        $this->get($this->reportUrl('ledger', $dates + ['project_id' => $this->rivalProject->id]))->assertSessionHasErrors('project_id');
        $this->get($this->reportUrl('ledger', $dates + ['category_id' => $this->category('Secret Rival Category', $this->rival)->id]))->assertSessionHasErrors('category_id');
        $this->get($this->reportUrl('ledger', $dates + ['status' => 'stolen']))->assertSessionHasErrors('status');
    }

    // ---- Earned value ----

    /**
     * The worked example, as of 20 March 2026 (amounts in santim):
     *
     *   task  status       estimate    due      progress  planned by 20 Mar   earned x 2
     *   1     done        10,000,000    1 Mar   2 halves     10,000,000       20,000,000
     *   2     in progress  5,000,001   15 Mar   1 half        5,000,001        5,000,001
     *   3     to do        3,000,000   10 Apr   0                     0                0
     *   4     done         2,000,000   none     2 halves   (not scheduled)     4,000,000
     *   5     in progress  1,000,000   none     1 half     (not scheduled)     1,000,000
     *   6     to do          500,000   20 Mar   0               500,000                0
     *
     *   PV  = 10,000,000 + 5,000,001 + 500,000        = 15,500,001   (ETB 155,000.01)
     *   2EV = 30,000,001, so EV = 15,000,000.5        -> shown as ETB 150,000.01
     *   AC  = spent                                   = 18,050,025   (ETB 180,500.25)
     *   CV  = EV - AC = (30,000,001 - 36,100,050) / 2 = -3,050,024.5 -> -ETB 30,500.25
     *   SV  = EV - PV = (30,000,001 - 31,000,002) / 2 =   -500,000.5 -> -ETB 5,000.01
     *   CPI = 30,000,001 / 36,100,050 = 0.8310...     -> 0.83
     *   SPI = 30,000,001 / 31,000,002 = 0.9677...     -> 0.97
     */
    public function test_earned_value_matches_the_worked_example(): void
    {
        $report = EarnedValue::build($this->organization, $this->project, '2026-03-20', '2026-03-20');

        $this->assertSame(215_000_01, $report->budgetAtCompletion);
        $this->assertSame(155_000_01, $report->plannedValue);
        $this->assertSame(30_000_001, $report->earnedHalves);
        $this->assertSame(150_000_01, $report->earnedValue());
        $this->assertSame(180_500_25, $report->actualCost);
        $this->assertSame(-30_500_25, $report->costVariance());
        $this->assertSame(-5_000_01, $report->scheduleVariance());
        $this->assertSame('0.83', $report->cpi());
        $this->assertSame('0.97', $report->spi());
        $this->assertSame(['Survey', 'Permits'], $report->notScheduled()->map(fn (array $row) => $row['task']->title)->all());
    }

    public function test_the_as_of_date_decides_what_was_planned(): void
    {
        // Only task 1 was due by 10 March: PV = 10,000,000, SV = (30,000,001 - 20,000,000) / 2 = 5,000,000.5, SPI = 1.50.
        $early = EarnedValue::build($this->organization, $this->project, '2026-03-10', '2026-03-20');

        $this->assertSame(100_000_00, $early->plannedValue);
        $this->assertSame(50_000_01, $early->scheduleVariance());
        $this->assertSame('1.50', $early->spi());
        // Earned value and actual cost do not depend on the date.
        $this->assertSame(150_000_01, $early->earnedValue());
        $this->assertSame('0.83', $early->cpi());

        // Everything with a due date is due by the end of April: PV = 18,500,001.
        $this->assertSame(185_000_01, EarnedValue::build($this->organization, $this->project, '2026-04-30', '2026-03-20')->plannedValue);
    }

    public function test_an_index_is_not_available_when_its_divisor_is_zero(): void
    {
        // Nothing was due before February: no planned value, so no SPI.
        $before = EarnedValue::build($this->organization, $this->project, '2026-02-01', '2026-03-20');
        $this->assertSame(0, $before->plannedValue);
        $this->assertNull($before->spi());
        $this->assertSame('0.83', $before->cpi());

        // A project with work done and nothing spent: no CPI.
        $fresh = Project::factory()->for($this->organization)->create(['code' => 'NEW']);
        Task::factory()->for($fresh)->create(['status' => TaskStatus::Done, 'estimated_cost_santim' => 1_000_00, 'due_date' => '2026-03-01']);
        $report = EarnedValue::build($this->organization, $fresh, '2026-03-20', '2026-03-20');

        $this->assertSame(0, $report->actualCost);
        $this->assertNull($report->cpi());
        $this->assertSame('1.00', $report->spi());
        $this->assertSame(1_000_00, $report->costVariance());

        $this->actingAs($this->owner)->get($this->reportUrl('earned-value', ['project_id' => $fresh->id]))
            ->assertOk()->assertSee('n/a')->assertSee('1.00');

        // No tasks at all: both are unavailable.
        $empty = EarnedValue::build($this->organization, $this->arada, '2026-03-20', '2026-03-20');
        $this->assertNull($empty->spi());
        $this->assertSame('0.00', $empty->cpi());
    }

    public function test_ratios_are_rounded_to_two_decimals_with_whole_numbers(): void
    {
        $this->assertNull(EarnedValue::ratio(5, 0));
        $this->assertSame('0.00', EarnedValue::ratio(0, 7));
        $this->assertSame('0.33', EarnedValue::ratio(1, 3));
        $this->assertSame('0.67', EarnedValue::ratio(2, 3));
        $this->assertSame('0.13', EarnedValue::ratio(1, 8)); // 0.125 rounds up
        $this->assertSame('12.50', EarnedValue::ratio(25, 2));
        $this->assertSame('-0.50', EarnedValue::ratio(1, -2));
        $this->assertSame(3, EarnedValue::half(5));
        $this->assertSame(-3, EarnedValue::half(-5));
        $this->assertSame(2, EarnedValue::half(4));
    }

    public function test_the_earned_value_screen_shows_the_figures_and_what_they_mean(): void
    {
        // The as-of date defaults to today, 20 March.
        $this->actingAs($this->viewer)->get($this->reportUrl('earned-value', ['project_id' => $this->project->id]))
            ->assertOk()
            ->assertSee('ETB 155,000.01')
            ->assertSee('ETB 150,000.01')
            ->assertSee('ETB 180,500.25')
            ->assertSee('-ETB 30,500.25')
            ->assertSee('-ETB 5,000.01')
            ->assertSee('0.83')
            ->assertSee('0.97')
            ->assertSee('CPI below 1.00 means the work done has cost more than planned.')
            ->assertSee('Not scheduled')
            ->assertSee('BOR-4 Survey')
            ->assertDontSee('Secret Rival');

        $this->get($this->reportUrl('earned-value', ['project_id' => $this->project->id, 'as_of' => '2026-03-10']))
            ->assertOk()->assertSee('1.50')->assertSee('ETB 50,000.01');

        $this->get($this->reportUrl('earned-value', ['project_id' => $this->project->id, 'as_of' => 'soon']))->assertSessionHasErrors('as_of');
    }

    public function test_the_earned_value_report_is_downloaded_as_a_pdf(): void
    {
        $response = $this->actingAs($this->member)->get($this->reportUrl('earned-value', ['project_id' => $this->project->id, 'as_of' => '2026-03-10', 'format' => 'pdf']));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="earned-value-BOR-2026-03-10.pdf"');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertGreaterThan(3_000, strlen($response->getContent()));
    }

    // ---- Spreadsheet safety ----

    public function test_text_that_a_spreadsheet_would_run_as_a_formula_is_neutralised(): void
    {
        foreach (['=1+1', '+1', '-1', '@SUM(A1)', "\t=1", "\r=1"] as $dangerous) {
            $this->assertSame("'".$dangerous, Sheet::text($dangerous));
        }

        foreach (['Abay Builders', 'ደረጃ ሲሚንቶ', '1,500.00', 'a=b', '', null] as $harmless) {
            $this->assertSame((string) $harmless, Sheet::text($harmless));
        }
    }
}
