<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Projects\Documents;
use App\Support\Tasks\Dependencies;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The data the browser tests (tests/Browser) run against. Only for a
 * throwaway test database: it uses fixed, public passwords.
 *
 *  owner@browser.test   owns "Test Builders" (Business plan), has seen the tour
 *  new@browser.test     a member of it who has not seen the tour yet
 */
class BrowserTestSeeder extends Seeder
{
    public const PASSWORD = 'Browser-Test-Pass-2026';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('The browser test data is never seeded in production.');
        }

        DB::transaction(function () {
            $owner = User::forceCreate(['name' => 'Abebe Owner', 'email' => 'owner@browser.test', 'password' => self::PASSWORD, 'email_verified_at' => now(), 'tour_completed_at' => now()]);
            $newcomer = User::forceCreate(['name' => 'Hanna Newcomer', 'email' => 'new@browser.test', 'password' => self::PASSWORD, 'email_verified_at' => now()]);

            $organization = Organization::create(['name' => 'Test Builders']);
            $organization->users()->attach($owner, ['role' => Role::Owner->value]);
            $organization->users()->attach($newcomer, ['role' => Role::Member->value]);
            Subscription::updateOrCreate(['organization_id' => $organization->id], ['plan' => 'business', 'status' => 'active', 'trial_ends_at' => null, 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);

            $project = $organization->projects()->create(['name' => 'Bole Tower', 'code' => 'BOL', 'budget_santim' => 1_000_000_00, 'start_date' => today()->subDays(5)]);

            $tasks = [];
            foreach ([
                ['Excavation', -5, 3, TaskStatus::Done],
                ['Foundation', 4, 15, TaskStatus::InProgress],
                ['Columns and slabs', 16, 40, TaskStatus::Todo],
            ] as [$title, $start, $due, $status]) {
                $task = $project->tasks()->make([
                    'title' => $title,
                    'estimated_cost_santim' => 100_000_00,
                    'status' => $status,
                    'priority' => TaskPriority::Medium,
                    'start_date' => today()->addDays($start),
                    'due_date' => today()->addDays($due),
                    'assignee_id' => $owner->id,
                ]);
                $task->created_by = $owner->id;
                $task->save();
                $tasks[] = $task;
            }
            Dependencies::add($tasks[1], $tasks[0]);
            Dependencies::add($tasks[2], $tasks[1]);

            Documents::create($project, 'Site meeting', "# Decisions\n\n- Start **BOL-2** on Monday", null, $owner);
        });

        $this->command?->info('Browser test data created.');
    }
}
