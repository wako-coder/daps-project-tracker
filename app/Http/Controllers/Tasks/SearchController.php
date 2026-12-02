<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Billing\PlanLimits;
use App\Support\Search\Search;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Readable by every member of the organization, viewers included. */
class SearchController extends Controller
{
    public function __invoke(Request $request, Organization $organization): View
    {
        $term = Search::term($request->query('q'));

        return view('search.index', [
            'organization' => $organization,
            'term' => $term,
            'projects' => Search::projects($organization, $term),
            'documents' => PlanLimits::for($organization)->allows('documents') ? Search::documents($organization, $term) : collect(),
            'tasks' => $term === '' ? null : Search::tasks($organization, $term)->appends(['q' => $term]),
        ]);
    }
}
