<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Jobs\BuildReportExport;
use App\Models\Organization;
use App\Models\ReportExport;
use App\Reports\ExpenseLedger;
use App\Reports\Sheet;
use App\Support\Billing\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report files prepared in the background (the expense ledger, which can be
 * large). Like the reports themselves, open to every member; a file can be
 * downloaded only by the person who asked for it.
 */
class ReportExportController extends Controller
{
    public function store(Request $request, Organization $organization): RedirectResponse
    {
        // "screen" is the form's View button: nothing to build, just show the ledger.
        $validator = Validator::make($request->all(), [
            'format' => ['required', Rule::in([...Sheet::FORMATS, 'screen'])],
            ...ExpenseLedger::rules($organization),
        ]);
        ExpenseLedger::limitRange($validator);

        if ($validator->fails()) {
            return redirect()->route('reports.index', $organization)->withErrors($validator)->withInput();
        }

        $input = $validator->validated();

        if ($input['format'] !== 'screen') {
            PlanLimits::for($organization)->ensureAllows('exports', 'format');
        }
        $ledger = ExpenseLedger::for($organization, $input);

        if ($input['format'] === 'screen') {
            return redirect()->route('reports.show', [$organization, 'ledger'] + array_filter($ledger->filters, fn ($value) => $value !== null));
        }

        $export = $organization->reportExports()->create([
            'user_id' => $request->user()->getKey(),
            'type' => 'ledger',
            'format' => $input['format'],
            'params' => $ledger->filters,
            'status' => 'queued',
        ]);

        BuildReportExport::dispatch($organization->getKey(), $export->getKey());

        return redirect()->to(route('reports.index', $organization).'#exports')
            ->with('status', __('Your export is being prepared. You will be notified when it is ready.'));
    }

    public function download(Request $request, Organization $organization, ReportExport $reportExport): StreamedResponse
    {
        // Someone else's export does not exist as far as this user is concerned.
        abort_unless($reportExport->user_id === $request->user()->getKey(), 404);
        abort_unless(self::available($reportExport), 404);

        $disk = Storage::disk($reportExport->disk);
        abort_unless($disk->exists($reportExport->path), 404);

        $ledger = ExpenseLedger::for($organization, $reportExport->params);

        return $disk->download($reportExport->path, $ledger->fileName($reportExport->format));
    }

    /** Ready, with a file, and not past its 24 hours. */
    public static function available(ReportExport $export): bool
    {
        return $export->status === 'done' && $export->path !== null && $export->expires_at?->isFuture() === true;
    }
}
