<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\View\View;

/** The page around the board; the board itself is the Livewire component App\Livewire\TaskBoard. */
class TaskBoardController extends Controller
{
    public function __invoke(Organization $organization, Project $project): View
    {
        return view('tasks.board', ['organization' => $organization, 'project' => $project]);
    }
}
