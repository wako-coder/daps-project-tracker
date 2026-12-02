<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Reports\Sheet;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Everything an organization has entered, as one Excel workbook, for the
 * owner to keep or take elsewhere. Available on every plan. Uploaded files
 * are listed (name, size, where they belong) and are downloaded from their
 * own pages.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, Organization $organization): BinaryFileResponse
    {
        $id = $organization->getKey();
        $path = storage_path('app/private/data-export-'.Str::uuid().'.xlsx');
        @mkdir(dirname($path), 0775, true);

        $sheet = Sheet::create($path, 'xlsx');
        $first = true;

        $add = function (string $name, array $titles, iterable $rows, array $moneyColumns = []) use ($sheet, &$first) {
            $first ? $sheet->name($name) : $sheet->sheet($name);
            $first = false;
            $sheet->heading($titles);

            foreach ($rows as $row) {
                $values = array_values((array) $row);

                foreach ($values as $index => $value) {
                    $values[$index] = in_array($index, $moneyColumns, true) ? $sheet->money((int) $value) : Sheet::text($value === null ? null : (string) $value);
                }

                $sheet->row($values);
            }
        };

        // Every query names the organization, on top of the database's own row-level security.
        $add('Members', ['Name', 'Email', 'Role', 'Member since'], DB::table('organization_user as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')->where('m.organization_id', $id)->orderBy('u.name')
            ->get(['u.name', 'u.email', 'm.role', 'm.created_at']));

        $add('Projects', ['Code', 'Name', 'Status', 'Start date', 'End date', 'Client', 'Budget', 'Description'], DB::table('projects')
            ->where('organization_id', $id)->orderBy('id')
            ->get(['code', 'name', 'status', 'start_date', 'end_date', 'client_name', 'budget_santim', 'description']), [6]);

        $add('Budget lines', ['Project', 'Category', 'Amount'], DB::table('budget_lines as l')
            ->join('projects as p', 'p.id', '=', 'l.project_id')->join('budget_categories as c', 'c.id', '=', 'l.budget_category_id')
            ->where('l.organization_id', $id)->orderBy('p.id')->orderBy('c.position')
            ->get(['p.code', 'c.name', 'l.amount_santim']), [2]);

        $add('Tasks', ['Project', 'Number', 'Title', 'Status', 'Priority', 'Assignee', 'Start date', 'Due date', 'Completed', 'Estimated cost', 'Description'], DB::table('tasks as t')
            ->join('projects as p', 'p.id', '=', 't.project_id')->leftJoin('users as u', 'u.id', '=', 't.assignee_id')
            ->where('t.organization_id', $id)->orderBy('p.id')->orderBy('t.number')
            ->select(['p.code', 't.number', 't.title', 't.status', 't.priority', 'u.email', 't.start_date', 't.due_date', 't.completed_at', 't.estimated_cost_santim', 't.description'])
            ->cursor()->map(fn ($t) => [$t->code, $t->number, $t->title, $t->status, $t->priority, $t->email, $t->start_date, $t->due_date, $t->completed_at, $t->estimated_cost_santim, $t->description]), [9]);

        $add('Expenses', ['Project', 'Date', 'Category', 'Vendor', 'Reference', 'Status', 'Entered by', 'Decided by', 'Amount', 'Description'], DB::table('expenses as e')
            ->join('projects as p', 'p.id', '=', 'e.project_id')->join('budget_categories as c', 'c.id', '=', 'e.budget_category_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.created_by')->leftJoin('users as d', 'd.id', '=', 'e.decided_by')
            ->where('e.organization_id', $id)->orderBy('e.spent_on')->orderBy('e.id')
            ->select(['p.code', 'e.spent_on', 'c.name', 'e.vendor', 'e.reference_no', 'e.status', 'u.email', 'd.email as decided_email', 'e.amount_santim', 'e.description'])
            ->cursor()->map(fn ($e) => [$e->code, $e->spent_on, $e->name, $e->vendor, $e->reference_no, $e->status, $e->email, $e->decided_email ?? null, $e->amount_santim, $e->description]), [8]);

        $add('Comments', ['Project', 'Task number', 'Author', 'Written', 'Comment'], DB::table('comments as c')
            ->join('tasks as t', 't.id', '=', 'c.task_id')->join('projects as p', 'p.id', '=', 't.project_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.organization_id', $id)->whereNull('c.deleted_at')->orderBy('c.id')
            ->select(['p.code', 't.number', 'u.email', 'c.created_at', 'c.body'])
            ->cursor()->map(fn ($c) => [$c->code, $c->number, $c->email, $c->created_at, $c->body]));

        $add('Task fields', ['Project', 'Task number', 'Field', 'Value'], DB::table('custom_field_values as v')
            ->join('custom_fields as f', 'f.id', '=', 'v.custom_field_id')->join('tasks as t', 't.id', '=', 'v.task_id')->join('projects as p', 'p.id', '=', 't.project_id')
            ->where('v.organization_id', $id)->orderBy('p.id')->orderBy('t.number')->orderBy('f.position')
            ->get(['p.code', 't.number', 'f.name', 'v.value']));

        $add('Risks and issues', ['Project', 'Kind', 'Title', 'Likelihood', 'Impact', 'Status', 'Owner', 'Review by', 'Response', 'Description'], DB::table('risks as r')
            ->join('projects as p', 'p.id', '=', 'r.project_id')->leftJoin('users as u', 'u.id', '=', 'r.owner_id')
            ->where('r.organization_id', $id)->orderBy('p.id')->orderBy('r.id')
            ->get(['p.code', 'r.kind', 'r.title', 'r.likelihood', 'r.impact', 'r.status', 'u.email', 'r.review_date', 'r.response', 'r.description']));

        $add('Time', ['Project', 'Task number', 'Person', 'Date', 'Minutes', 'Hourly rate', 'Cost', 'Note'], DB::table('time_entries as e')
            ->join('projects as p', 'p.id', '=', 'e.project_id')->leftJoin('tasks as t', 't.id', '=', 'e.task_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.organization_id', $id)->orderBy('e.spent_on')->orderBy('e.id')
            ->get(['p.code', 't.number', 'u.email', 'e.spent_on', 'e.minutes', 'e.hourly_rate_santim', 'e.cost_santim', 'e.note']), [5, 6]);

        $add('Documents', ['Project', 'Title', 'Version', 'Last saved', 'Text'], DB::table('documents as d')
            ->join('projects as p', 'p.id', '=', 'd.project_id')->where('d.organization_id', $id)->orderBy('p.id')->orderBy('d.id')
            ->select(['p.code', 'd.title', 'd.version', 'd.updated_at', 'd.body'])
            ->cursor()->map(fn ($d) => [$d->code, $d->title, $d->version, $d->updated_at, $d->body]));

        $add('Files', ['Name', 'Type', 'Size in bytes', 'Uploaded', 'Belongs to'], DB::table('attachments')
            ->where('organization_id', $id)->orderBy('id')
            ->get(['original_name', 'mime', 'size_bytes', 'created_at', 'attachable_type']));

        $add('Audit log', ['When (UTC)', 'Who', 'Action', 'Subject', 'Details'], DB::table('audit_events as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->where('a.organization_id', $id)->orderBy('a.id')
            ->select(['a.created_at', 'u.email', 'a.action', 'a.subject_label', 'a.changes'])
            ->cursor()->map(fn ($a) => [$a->created_at, $a->email ?? 'system', $a->action, $a->subject_label, $a->changes]));

        $sheet->close();

        Audit::record($organization, 'organization.data_exported', $organization, [], $organization->name);

        return response()->download($path, 'organization-data-'.$organization->slug.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }
}
