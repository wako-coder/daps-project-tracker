<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExpenseStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\BudgetFigures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The public API, version 1. Every request is for the organization of its
 * access token (see AuthenticateApiToken); every query is limited to it by
 * the model scope and by the database. Money is always whole santim.
 */
class ApiController extends Controller
{
    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    public function organizationInfo(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        return response()->json(['data' => [
            'id' => $organization->id,
            'name' => $organization->name,
            'currency' => $organization->currency,
            'timezone' => $organization->timezone,
            'token' => ['name' => $request->attributes->get('api_token')->name, 'ability' => $request->attributes->get('api_token')->ability],
        ]]);
    }

    public function projects(Request $request): JsonResponse
    {
        $page = $this->organization($request)->projects()->withCostTotals()->orderBy('id')->paginate(50);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Project $project) => $this->project($project))->values(),
            'meta' => $this->meta($page),
        ]);
    }

    public function project(Project $project): array
    {
        return [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'status' => $project->status->value,
            'start_date' => $project->start_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
            'client_name' => $project->client_name,
            'budget_santim' => (int) $project->budget_santim,
            'spent_santim' => $project->spent(),
            'pending_santim' => $project->pending(),
            'planned_santim' => $project->committed(),
            'updated_at' => $project->updated_at?->toIso8601String(),
        ];
    }

    public function showProject(Request $request, int $projectId): JsonResponse
    {
        return response()->json(['data' => $this->project($this->findProject($request, $projectId))]);
    }

    public function budget(Request $request, int $projectId): JsonResponse
    {
        $figures = BudgetFigures::forProject($project = $this->findProject($request, $projectId));

        return response()->json(['data' => [
            'project_id' => $project->id,
            'revision' => (int) $project->budget_version,
            'budget_santim' => $figures->budget,
            'spent_santim' => $figures->actual,
            'pending_santim' => $figures->pending,
            'remaining_santim' => $figures->remaining(),
            'planned_santim' => $figures->planned,
            'forecast_santim' => $figures->forecast(),
            'categories' => array_map(fn (array $row) => [
                'category' => $row['category'],
                'budget_santim' => $row['budget'],
                'spent_santim' => $row['actual'],
                'pending_santim' => $row['pending'],
                'remaining_santim' => $row['remaining'],
            ], $figures->categories),
        ]]);
    }

    public function tasks(Request $request, int $projectId): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::enum(TaskStatus::class)]]);

        $page = $this->findProject($request, $projectId)->tasks()
            ->with('assignee:id,name,email')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('number')->paginate(100);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Task $task) => $this->task($task))->values(),
            'meta' => $this->meta($page),
        ]);
    }

    public function createTask(Request $request, int $projectId): JsonResponse
    {
        $project = $this->findProject($request, $projectId);
        $data = $this->validateTask($request, $project, creating: true);

        $task = $project->tasks()->create($data);

        return response()->json(['data' => $this->task($task->fresh('assignee'))], 201);
    }

    public function updateTask(Request $request, int $projectId, int $taskId): JsonResponse
    {
        $project = $this->findProject($request, $projectId);
        $task = $project->tasks()->findOrFail($taskId);

        $task->update($this->validateTask($request, $project, creating: false));

        return response()->json(['data' => $this->task($task->fresh('assignee'))]);
    }

    public function expenses(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ExpenseStatus::class)],
            'project_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $page = $this->organization($request)->expenses()->with('category:id,name')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('spent_on', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('spent_on', '<=', $v))
            ->orderBy('spent_on')->orderBy('id')->paginate(100);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Expense $expense) => [
                'id' => $expense->id,
                'project_id' => $expense->project_id,
                'task_id' => $expense->task_id,
                'category' => $expense->category?->name,
                'amount_santim' => $expense->amount_santim,
                'spent_on' => $expense->spent_on->toDateString(),
                'vendor' => $expense->vendor,
                'reference_no' => $expense->reference_no,
                'description' => $expense->description,
                'status' => $expense->status->value,
                'corrects_id' => $expense->corrects_id,
                'decided_at' => $expense->decided_at?->toIso8601String(),
                'paid_at' => $expense->paid_at?->toIso8601String(),
            ])->values(),
            'meta' => $this->meta($page),
        ]);
    }

    private function findProject(Request $request, int $projectId): Project
    {
        return $this->organization($request)->projects()->withCostTotals()->findOrFail($projectId);
    }

    /** @return array<string, mixed> */
    private function validateTask(Request $request, Project $project, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        $data = $request->validate([
            'title' => [$required, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estimated_cost_santim' => [$creating ? 'required' : 'sometimes', 'integer', 'min:0', 'max:999999999999'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            // Only a member of this organization can be given a task.
            'assignee_id' => ['sometimes', 'nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $project->organization_id)],
        ]);

        return $data;
    }

    /** @return array<string, mixed> */
    private function task(Task $task): array
    {
        return [
            'id' => $task->id,
            'project_id' => $task->project_id,
            'reference' => $task->reference(),
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'estimated_cost_santim' => (int) $task->estimated_cost_santim,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name, 'email' => $task->assignee->email] : null,
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'parent_id' => $task->parent_id,
            'updated_at' => $task->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, int> */
    private function meta($page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
