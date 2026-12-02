<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Projects\Documents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A project's documents. Everyone reads; people who can write tasks write pages. */
class DocumentController extends Controller
{
    public function index(Organization $organization, Project $project): View
    {
        return view('documents.index', [
            'organization' => $organization,
            'project' => $project,
            'documents' => Document::with(['children', 'editor:id,name'])->where('project_id', $project->id)->whereNull('parent_id')->orderBy('title')->get(),
        ]);
    }

    public function create(Request $request, Organization $organization, Project $project): View
    {
        $document = new Document;
        $document->forceFill(['project_id' => $project->id, 'parent_id' => $request->integer('parent') ?: null, 'version' => 0]);

        return $this->form($organization, $project, $document);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $this->validated($request, $project, null);

        if (Document::where('project_id', $project->id)->count() >= Documents::LIMIT) {
            throw ValidationException::withMessages(['title' => __('A project can have up to :limit pages.', ['limit' => Documents::LIMIT])]);
        }

        $document = Documents::create($project, $data['title'], $data['body'] ?? null, $data['parent_id'] ?? null, $request->user());

        return redirect()->route('documents.show', [$organization, $project, $document->id])->with('status', __('Page created.'));
    }

    public function show(Organization $organization, Project $project, int $documentId): View
    {
        $document = $this->find($project, $documentId)->load(['parent', 'children', 'editor:id,name']);

        return view('documents.show', [
            'organization' => $organization,
            'project' => $project,
            'document' => $document,
            'html' => Documents::html($document, $project, fn (int $taskId) => route('tasks.show', [$organization, $project, $taskId])),
        ]);
    }

    public function edit(Organization $organization, Project $project, int $documentId): View
    {
        return $this->form($organization, $project, $this->find($project, $documentId));
    }

    public function update(Request $request, Organization $organization, Project $project, int $documentId): RedirectResponse
    {
        $document = $this->find($project, $documentId);
        $data = $this->validated($request, $project, $document) + $request->validate(['version' => ['required', 'integer', 'min:1']]);

        Documents::update($document, $data['title'], $data['body'] ?? null, $data['parent_id'] ?? null, (int) $data['version'], $request->user());

        return redirect()->route('documents.show', [$organization, $project, $document->id])->with('status', __('Page saved.'));
    }

    public function destroy(Request $request, Organization $organization, Project $project, int $documentId): RedirectResponse
    {
        $document = $this->find($project, $documentId);

        // The person who made it, or someone who manages the organization.
        abort_unless($document->created_by === $request->user()->id || $request->user()->can('manage', $organization), 403);

        Documents::delete($document);

        return redirect()->route('documents.index', [$organization, $project])->with('status', __('Page deleted.'));
    }

    public function history(Organization $organization, Project $project, int $documentId): View
    {
        $document = $this->find($project, $documentId);

        return view('documents.history', [
            'organization' => $organization,
            'project' => $project,
            'document' => $document,
            'revisions' => $document->revisions()->with('user:id,name')->paginate(25),
        ]);
    }

    public function revision(Organization $organization, Project $project, int $documentId, int $version): View
    {
        $document = $this->find($project, $documentId);
        $revision = $document->revisions()->where('version', $version)->firstOrFail();

        return view('documents.revision', [
            'organization' => $organization,
            'project' => $project,
            'document' => $document,
            'revision' => $revision,
            'html' => Documents::html($revision),
        ]);
    }

    public function restore(Request $request, Organization $organization, Project $project, int $documentId, int $version): RedirectResponse
    {
        $document = $this->find($project, $documentId);
        Documents::restore($document, $document->revisions()->where('version', $version)->firstOrFail(), $request->user());

        return redirect()->route('documents.show', [$organization, $project, $document->id])->with('status', __('Version :version brought back as the newest version.', ['version' => $version]));
    }

    private function find(Project $project, int $documentId): Document
    {
        return Document::where('project_id', $project->id)->findOrFail($documentId);
    }

    private function form(Organization $organization, Project $project, Document $document): View
    {
        return view('documents.form', [
            'organization' => $organization,
            'project' => $project,
            'document' => $document,
            // A page can go under a top-level page; a page that has pages under it stays at the top.
            'parents' => $document->exists && $document->children()->exists() ? collect()
                : Document::where('project_id', $project->id)->whereNull('parent_id')->when($document->exists, fn ($q) => $q->whereKeyNot($document->id))->orderBy('title')->get(['id', 'title']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Project $project, ?Document $document): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:100000'],
            'parent_id' => ['nullable', 'integer',
                Rule::exists('documents', 'id')->where('project_id', $project->id)->whereNull('parent_id'),
                function (string $attribute, mixed $value, \Closure $fail) use ($document) {
                    if ($document !== null && ((int) $value === $document->id || $document->children()->exists())) {
                        $fail(__('A page that has pages under it cannot be put under another page.'));
                    }
                },
            ],
        ], ['parent_id.exists' => __('Choose a top-level page of this project.')]);
    }
}
