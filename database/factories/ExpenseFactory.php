<?php

namespace Database\Factories;

use App\Enums\ExpenseStatus;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Expense> */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'amount_santim' => fake()->numberBetween(100_00, 50_000_00),
            'spent_on' => today(),
            'vendor' => fake()->company(),
        ];
    }

    /** The category defaults to the project's organization's "Other". */
    public function configure(): static
    {
        return $this->afterMaking(function (Expense $expense) {
            $expense->budget_category_id ??= BudgetCategory::where('organization_id', $expense->project->organization_id)
                ->where('name', BudgetCategory::UNALLOCATED)->value('id');
        });
    }

    public function status(ExpenseStatus $status): static
    {
        return $this->afterMaking(fn (Expense $expense) => $expense->status = $status);
    }

    public function approved(): static
    {
        return $this->status(ExpenseStatus::Approved);
    }

    public function submitted(): static
    {
        return $this->status(ExpenseStatus::Submitted);
    }
}
