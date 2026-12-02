<?php

namespace Database\Seeders;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Budget\Budget;
use App\Support\Tasks\Dependencies;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A believable construction project for the pictures on the public page
 * (public/images/landing, taken by bin/landing-pictures.mjs).
 * Made through the same rules as real data. Never for production: it uses a
 * fixed, public password.
 *
 *   showcase@hojiko.test / Browser-Test-Pass-2026
 */
class ShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('The showcase data is never seeded in production.');
        }

        DB::transaction(function () {
            $owner = User::forceCreate(['name' => 'Selam Tesfaye', 'email' => 'showcase@hojiko.test', 'password' => BrowserTestSeeder::PASSWORD, 'email_verified_at' => now(), 'tour_completed_at' => now()]);
            $engineer = User::forceCreate(['name' => 'Dawit Bekele', 'email' => 'dawit@hojiko.test', 'password' => BrowserTestSeeder::PASSWORD, 'email_verified_at' => now(), 'tour_completed_at' => now()]);
            $foreman = User::forceCreate(['name' => 'Chaltu Abdi', 'email' => 'chaltu@hojiko.test', 'password' => BrowserTestSeeder::PASSWORD, 'email_verified_at' => now(), 'tour_completed_at' => now()]);

            $organization = Organization::create(['name' => 'Abay Construction']);
            $organization->forceFill(['receipt_required_above_santim' => 10_000_000_00])->save();
            $organization->users()->attach($owner, ['role' => Role::Owner->value]);
            $organization->users()->attach($engineer, ['role' => Role::Admin->value]);
            $organization->users()->attach($foreman, ['role' => Role::Member->value]);
            Subscription::updateOrCreate(['organization_id' => $organization->id], ['plan' => 'business', 'status' => 'active', 'trial_ends_at' => null, 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);

            $project = $organization->projects()->create([
                'name' => 'Bole Mixed-Use Building', 'code' => 'BMB', 'client_name' => 'Bole Sub-city Housing',
                'budget_santim' => 12_500_000_00, 'start_date' => today()->subWeeks(10), 'end_date' => today()->addWeeks(30), 'manager_id' => $engineer->id,
            ]);
            $category = fn (string $name) => BudgetCategory::where('organization_id', $organization->id)->where('name', $name)->value('id');
            Budget::revise($project, [
                $category('Labour') => 4_200_000_00, $category('Materials') => 6_300_000_00,
                $category('Transport') => 900_000_00, $category('Other') => 1_100_000_00,
            ], 'Split agreed with the client', $owner);

            $milestone = fn (string $name, int $weeks, bool $done = false) => $project->milestones()->create(['name' => $name, 'due_date' => today()->addWeeks($weeks), 'completed_at' => $done ? now() : null]);
            $permits = $milestone('Design and permits approved', -6, true);
            $foundation = $milestone('Foundation complete', 2);
            $structure = $milestone('Structure complete', 18);

            $tasks = [];
            foreach ([
                ['Building permit from the city', -10, -6, TaskStatus::Done, TaskPriority::High, $owner, $permits, 85_000_00],
                ['Site clearing and setting out', -6, -4, TaskStatus::Done, TaskPriority::Medium, $foreman, $foundation, 240_000_00],
                ['Excavation', -4, -1, TaskStatus::Done, TaskPriority::High, $foreman, $foundation, 960_000_00],
                ['Footings and foundation', -1, 2, TaskStatus::InProgress, TaskPriority::High, $engineer, $foundation, 2_350_000_00],
                ['Foundation inspection', 2, 2, TaskStatus::Todo, TaskPriority::High, $engineer, $foundation, 15_000_00],
                ['Columns, beams and slabs', 3, 14, TaskStatus::Todo, TaskPriority::High, $engineer, $structure, 4_100_000_00],
                ['Masonry walls', 10, 18, TaskStatus::Todo, TaskPriority::Medium, $foreman, $structure, 1_650_000_00],
                ['Electrical and plumbing', 15, 24, TaskStatus::Todo, TaskPriority::Medium, $foreman, null, 1_200_000_00],
            ] as [$title, $start, $due, $status, $priority, $assignee, $stone, $cost]) {
                $task = $project->tasks()->make([
                    'title' => $title, 'estimated_cost_santim' => $cost, 'status' => $status, 'priority' => $priority,
                    'start_date' => today()->addWeeks($start), 'due_date' => today()->addWeeks($due)->addDays($start === $due ? 1 : 0),
                    'assignee_id' => $assignee->id, 'milestone_id' => $stone?->id,
                ]);
                $task->created_by = $owner->id;
                $task->save();
                $tasks[] = $task;
            }
            for ($i = 1; $i < count($tasks); $i++) {
                Dependencies::add($tasks[$i], $tasks[$i - 1]);
            }

            // Spending so far: submitted by the foreman, approved by the owner (nobody approves their own).
            foreach ([
                [0, 'Other', 82_500_00, 'Addis Ababa City Administration', 'Permit fees', true],
                [1, 'Labour', 228_000_00, 'Daily labourers', 'Clearing crew, 12 days', true],
                [2, 'Transport', 186_400_00, 'Habesha Trucking', 'Spoil removal', true],
                [2, 'Labour', 702_000_00, 'Daily labourers', 'Excavation crew', true],
                [3, 'Materials', 1_420_000_00, 'Mugher Cement', 'Cement, 1,600 bags', true],
                [3, 'Materials', 868_500_00, 'Kality Steel', 'Reinforcement bars', true],
                [3, 'Transport', 54_000_00, 'Habesha Trucking', 'Steel delivery', false],
            ] as [$task, $category_name, $amount, $vendor, $description, $approve]) {
                $expense = new Expense(['task_id' => $tasks[$task]->id, 'budget_category_id' => $category($category_name), 'amount_santim' => $amount, 'spent_on' => today()->subDays(20 - $task * 4), 'vendor' => $vendor, 'description' => $description]);
                $expense->forceFill(['organization_id' => $organization->id, 'project_id' => $project->id, 'created_by' => $foreman->id])->save();
                ExpenseWorkflow::submit($expense, $foreman);
                if ($approve) {
                    ExpenseWorkflow::approve($expense, $owner);
                }
            }

            // Seen already, so the pictures show a quiet bell.
            DB::table('notifications')->whereIn('notifiable_id', [$owner->id, $engineer->id, $foreman->id])->update(['read_at' => now()]);
        });

        $this->command?->info('Showcase data created.');
    }
}
