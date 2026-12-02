<?php

namespace App\Support\Organizations;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Budget\Budget;
use Illuminate\Support\Facades\DB;

/** Helps a new organization get started: a sample project to look around in, and a short checklist. */
final class Onboarding
{
    public const SAMPLE_NAME = 'Sample: Office renovation';

    /**
     * A small, realistic project made through the same rules as real data,
     * so every screen has something to show. It is an ordinary project: the
     * owner can change it or delete it.
     */
    public static function createSampleProject(Organization $organization, User $by): Project
    {
        return DB::transaction(function () use ($organization, $by) {
            $project = $organization->projects()->create([
                'name' => self::SAMPLE_NAME,
                'description' => 'A made-up project to show how budgets, tasks and expenses fit together. Delete it when you no longer need it.',
                'budget_santim' => 500_000_00,
                'start_date' => today(),
                'end_date' => today()->addMonths(3),
                'manager_id' => $by->getKey(),
            ]);

            $category = fn (string $name) => BudgetCategory::where('organization_id', $organization->getKey())->where('name', $name)->value('id');

            Budget::revise($project, [
                $category('Labour') => 200_000_00,
                $category('Materials') => 220_000_00,
                $category('Transport') => 30_000_00,
                $category('Other') => 50_000_00,
            ], 'Split by category', $by);

            $survey = $project->tasks()->create(['title' => 'Site survey and measurements', 'estimated_cost_santim' => 25_000_00, 'status' => TaskStatus::Done, 'priority' => TaskPriority::Medium, 'assignee_id' => $by->getKey()]);
            $project->tasks()->create(['title' => 'Electrical rewiring', 'estimated_cost_santim' => 180_000_00, 'status' => TaskStatus::InProgress, 'priority' => TaskPriority::High, 'assignee_id' => $by->getKey(), 'due_date' => today()->addWeeks(2)]);
            $project->tasks()->create(['title' => 'Interior painting', 'estimated_cost_santim' => 120_000_00, 'status' => TaskStatus::Todo, 'priority' => TaskPriority::Low, 'due_date' => today()->addWeeks(6)]);

            // One expense already approved (so "spent" shows a figure) and one still a draft.
            // Small enough to need no receipt. The creator of a brand-new organization is its only approver,
            // which is the one case where approving your own expense is allowed (and flagged in the audit log).
            $paid = new Expense(['task_id' => $survey->getKey(), 'budget_category_id' => $category('Transport'), 'amount_santim' => 950_00, 'spent_on' => today(), 'vendor' => 'Sample Taxi', 'description' => 'Travel to the site for the survey']);
            $paid->forceFill(['organization_id' => $organization->getKey(), 'project_id' => $project->getKey(), 'created_by' => $by->getKey()])->save();
            ExpenseWorkflow::submit($paid, $by);
            ExpenseWorkflow::approve($paid, $by);

            $draft = new Expense(['budget_category_id' => $category('Materials'), 'amount_santim' => 800_00, 'spent_on' => today(), 'vendor' => 'Sample Hardware', 'description' => 'Cable ties and tape']);
            $draft->forceFill(['organization_id' => $organization->getKey(), 'project_id' => $project->getKey(), 'created_by' => $by->getKey()])->save();

            return $project;
        });
    }

    /**
     * The first things worth doing, each with whether it is done yet.
     *
     * @return list<array{key: string, done: bool}>
     */
    public static function checklist(Organization $organization): array
    {
        $id = $organization->getKey();
        $realProjects = DB::table('projects')->where('organization_id', $id)->where('name', '!=', self::SAMPLE_NAME);

        return [
            ['key' => 'invite', 'done' => DB::table('organization_user')->where('organization_id', $id)->count() > 1
                || DB::table('invitations')->where('organization_id', $id)->exists()],
            ['key' => 'project', 'done' => (clone $realProjects)->exists()],
            ['key' => 'budget', 'done' => DB::table('budget_revisions')->whereIn('project_id', (clone $realProjects)->select('id'))->where('version', '>', 1)->exists()],
            ['key' => 'expense', 'done' => DB::table('expenses')->whereIn('project_id', (clone $realProjects)->select('id'))->exists()],
        ];
    }
}
