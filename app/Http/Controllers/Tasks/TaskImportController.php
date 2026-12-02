<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Jobs\ImportTasks;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TaskImport;
use App\Support\Tasks\CustomFields;
use App\Support\Tasks\TaskImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Importing a CSV task list: upload, say which column is which, check, then run. */
class TaskImportController extends Controller
{
    public function create(Organization $organization, Project $project): View
    {
        return view('tasks.import.create', [
            'organization' => $organization,
            'project' => $project,
            'recent' => TaskImport::where('project_id', $project->id)->latest()->limit(5)->get(),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.(TaskImporter::MAX_BYTES / 1024), 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ], ['file.mimes' => __('Upload a CSV file. In Excel or Google Sheets, use "Save as" or "Download" and choose CSV.')]);

        $disk = (string) config('tracker.attachments_disk');
        $path = Storage::disk($disk)->putFileAs("org-{$organization->id}/imports", $request->file('file'), Str::uuid().'.csv');

        $import = new TaskImport(['date_order' => 'dmy']);
        $import->forceFill([
            'organization_id' => $organization->id,
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'original_name' => Str::limit($request->file('file')->getClientOriginalName(), 250, ''),
            'path' => $path,
        ]);

        [$headers, $rows] = TaskImporter::read($import);

        if ($headers === []) {
            Storage::disk($disk)->delete($path);
            throw ValidationException::withMessages(['file' => __('The file is empty.')]);
        }

        $import->mapping = TaskImporter::guess($headers, CustomFields::for($project));
        $import->rows = count($rows);
        $import->save();

        return redirect()->route('imports.show', [$organization, $project, $import->id]);
    }

    public function show(Organization $organization, Project $project, int $importId): View
    {
        $import = $this->find($project, $importId);
        $fields = CustomFields::for($project);

        [$headers, $rows] = $import->status === 'mapping' ? TaskImporter::read($import) : [[], []];

        return view('tasks.import.show', [
            'organization' => $organization,
            'project' => $project,
            'import' => $import,
            'headers' => $headers,
            'samples' => array_slice($rows, 0, 3),
            'targets' => $this->targets($fields),
            'checked' => $import->status === 'mapping' && array_filter((array) $import->mapping) !== [] ? TaskImporter::check($import, $project) : null,
        ]);
    }

    public function update(Request $request, Organization $organization, Project $project, int $importId): RedirectResponse
    {
        $import = $this->find($project, $importId, 'mapping');
        $targets = array_keys($this->targets(CustomFields::for($project)));

        $data = $request->validate([
            'mapping' => ['array', 'max:'.TaskImporter::MAX_COLUMNS],
            'mapping.*' => ['nullable', Rule::in($targets)],
            'date_order' => ['required', Rule::in(['dmy', 'mdy'])],
        ]);

        $mapping = array_filter($data['mapping'] ?? []);
        $counts = array_count_values($mapping);
        foreach ($counts as $target => $count) {
            if ($count > 1 && ! str_starts_with($target, 'field:')) {
                throw ValidationException::withMessages(['mapping' => __('Each kind of information can come from one column only.')]);
            }
        }

        $import->update(['mapping' => $mapping, 'date_order' => $data['date_order']]);

        return redirect()->route('imports.show', [$organization, $project, $import->id]);
    }

    public function confirm(Organization $organization, Project $project, int $importId): RedirectResponse
    {
        $import = $this->find($project, $importId, 'mapping');

        if (! in_array('title', (array) $import->mapping, true)) {
            throw ValidationException::withMessages(['mapping' => __('Choose the column that holds the task titles.')]);
        }

        if (TaskImporter::check($import, $project)['errors'] !== []) {
            throw ValidationException::withMessages(['mapping' => __('Fix the problems in the file first, then upload it again.')]);
        }

        $import->forceFill(['status' => 'queued'])->save();
        ImportTasks::dispatch($organization->id, $import->id);

        return redirect()->route('imports.show', [$organization, $project, $import->id])->with('status', __('The import has started.'));
    }

    private function find(Project $project, int $importId, ?string $status = null): TaskImport
    {
        $import = TaskImport::where('project_id', $project->id)->findOrFail($importId);

        abort_if($status !== null && $import->status !== $status, 404);

        return $import;
    }

    /** @return array<string, string> */
    private function targets($fields): array
    {
        return [
            'title' => __('Title'),
            'description' => __('Description'),
            'status' => __('Status'),
            'priority' => __('Priority'),
            'assignee' => __('Assignee (email or name)'),
            'start_date' => __('Start date'),
            'due_date' => __('Due date'),
            'labels' => __('Labels (separated by commas)'),
            'estimated_cost' => __('Estimated cost (ETB)'),
            ...$fields->mapWithKeys(fn ($field) => ['field:'.$field->id => __('Field: :name', ['name' => $field->name])])->all(),
        ];
    }
}
