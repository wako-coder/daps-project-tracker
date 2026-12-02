<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Projects\Portfolio;
use App\Support\Tasks\TaskList;
use Illuminate\View\View;

/** Every active project and its health on one page. */
class PortfolioController extends Controller
{
    public function __invoke(Organization $organization): View
    {
        $rows = Portfolio::for($organization, TaskList::today());

        return view('portfolio.show', [
            'organization' => $organization,
            'rows' => $rows,
            'counts' => [
                'red' => $rows->filter(fn ($row) => in_array('red', [$row['schedule'], $row['budget'], $row['risks']], true))->count(),
                'amber' => $rows->filter(fn ($row) => ! in_array('red', [$row['schedule'], $row['budget'], $row['risks']], true) && in_array('amber', [$row['schedule'], $row['budget'], $row['risks']], true))->count(),
            ],
        ]);
    }
}
