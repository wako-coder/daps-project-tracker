<?php

namespace App\Support\Projects;

use App\Models\Document;
use App\Models\DocumentRevision;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use App\Support\Collaboration\Mentions;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Project documents: saving (with a version check, so two people editing at
 * once cannot overwrite each other), their history, and turning the Markdown
 * into safe HTML.
 */
class Documents
{
    /** Most pages a project can have. */
    public const LIMIT = 500;

    public static function create(Project $project, string $title, ?string $body, ?int $parentId, User $by): Document
    {
        return DB::transaction(function () use ($project, $title, $body, $parentId, $by) {
            $document = new Document;
            $document->forceFill([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'parent_id' => $parentId,
                'title' => $title,
                'body' => $body,
                'version' => 1,
                'created_by' => $by->id,
                'updated_by' => $by->id,
            ])->save();

            self::keep($document, $by);
            Audit::record($project->organization_id, 'document.created', $document, [], $title, $project->id);
            self::notifyMentions($document, '', $by);

            return $document;
        });
    }

    /**
     * Save a new version. $basedOn is the version the editor started from: if
     * someone else has saved since, nothing is written and the person is told.
     */
    public static function update(Document $document, string $title, ?string $body, ?int $parentId, int $basedOn, User $by): Document
    {
        return DB::transaction(function () use ($document, $title, $body, $parentId, $basedOn, $by) {
            $current = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($current->version !== $basedOn) {
                throw ValidationException::withMessages(['body' => __(':name saved this page while you were editing (version :version). Your text is still in the box below: open the latest version in another tab, bring your changes together, then save again.', [
                    'name' => $current->editor?->name ?? __('Someone'),
                    'version' => $current->version,
                ])]);
            }

            if ($current->title === $title && (string) $current->body === (string) $body && $current->parent_id === $parentId) {
                return $current;
            }

            $before = (string) $current->body;
            $current->forceFill(['title' => $title, 'body' => $body, 'parent_id' => $parentId, 'version' => $current->version + 1, 'updated_by' => $by->id])->save();

            self::keep($current, $by);
            Audit::record($current->organization_id, 'document.updated', $current, ['version' => $current->version], $title, $current->project_id);
            self::notifyMentions($current, $before, $by);

            return $current;
        });
    }

    /** Bring back an earlier version, as a new version on top. */
    public static function restore(Document $document, DocumentRevision $revision, User $by): Document
    {
        return self::update($document, $revision->title, $revision->body, $document->parent_id, $document->version, $by);
    }

    public static function delete(Document $document): void
    {
        DB::transaction(function () use ($document) {
            $document->delete();
            Audit::record($document->organization_id, 'document.deleted', $document, [], $document->title, $document->project_id);
        });
    }

    /** The Markdown as HTML. Raw HTML in the text is shown as text, and unsafe links are dropped. */
    public static function html(Document|DocumentRevision $document, ?Project $project = null, ?callable $taskUrl = null): HtmlString
    {
        $body = (string) $document->body;

        // FHE-12 becomes a link to that task, when it is a task of this project.
        if ($project !== null && $taskUrl !== null && $project->code) {
            $numbers = $project->tasks()->pluck('id', 'number');
            $code = preg_quote($project->code, '/');

            $body = preg_replace_callback('/(?<![\w\/\[-])('.$code.')-(\d{1,9})(?![\w-])/', function (array $m) use ($numbers, $taskUrl) {
                $id = $numbers[(int) $m[2]] ?? null;

                return $id === null ? $m[0] : "[{$m[0]}]({$taskUrl($id)})";
            }, $body);
        }

        return new HtmlString(Str::markdown($body, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]));
    }

    private static function keep(Document $document, User $by): void
    {
        $revision = new DocumentRevision;
        $revision->forceFill([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'version' => $document->version,
            'title' => $document->title,
            'body' => $document->body,
            'user_id' => $by->id,
        ])->save();
    }

    /** Tell the members newly @mentioned in this version. */
    private static function notifyMentions(Document $document, string $before, User $by): void
    {
        $mentions = Mentions::for($document->project->organization);
        $already = $mentions->users($before)->map(fn (User $user) => $user->id)->all();
        $new = $mentions->users((string) $document->body)->reject(fn (User $user) => in_array($user->id, $already, true));

        if ($new->isNotEmpty()) {
            Notifier::documentMention($document, $by, $new);
        }
    }
}
