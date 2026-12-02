<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Organizations\DashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Where the organization's money stands and what needs the signed-in user. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, Organization $organization): View
    {
        $data = new DashboardData($organization, $request->user());
        $projects = $data->projects();
        $manages = (bool) $request->user()->roleIn($organization)?->canManage();

        $overspent = $projects->filter(fn (Project $project) => $project->spent() > $project->budget_santim);

        return view('dashboard.show', [
            'organization' => $organization,
            'totals' => $data->totals($projects),
            'projects' => $projects->take(DashboardData::TOP_PROJECTS),
            'overspent' => $overspent->values(),
            // Not yet over, but will be if the remaining tasks cost what they are estimated to.
            'forecastOver' => $projects->reject(fn (Project $project) => $overspent->contains($project))
                ->filter(fn (Project $project) => DashboardData::forecast($project) > $project->budget_santim)->values(),
            'manages' => $manages,
            'waiting' => $manages ? $data->waitingForApproval() : null,
            'myExpenses' => $manages ? null : $data->myExpenses(),
            'myTasks' => $data->myTasks(),
            'months' => $data->spendingByMonth(),
        ]);
    }
}
