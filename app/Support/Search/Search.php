<?php

namespace App\Support\Search;

use App\Models\Document;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Global search inside one organization: projects by name or code, tasks by
 * reference ("BOR-12" or "12") and by words in their title or description.
 */
final class Search
{
    public const MAX_LENGTH = 100;

    public const PROJECT_LIMIT = 10;

    private const MAX_WORDS = 10;

    /** What the person typed, made safe to hand to the database: at most 100 characters of valid text. */
    public static function term(mixed $input): string
    {
        if (! is_string($input) || ! mb_check_encoding($input, 'UTF-8')) {
            return '';
        }

        // Control characters (a null byte among them) are not text PostgreSQL accepts.
        $term = (string) preg_replace('/[\p{Cc}\p{Cn}\p{Cs}]+/u', ' ', $input);

        return trim(mb_substr(trim($term), 0, self::MAX_LENGTH));
    }

    /**
     * The words of a term, each reduced to letters, digits and combining marks
     * in any script. Nothing else ever reaches to_tsquery().
     *
     * @return list<string>
     */
    public static function words(string $term): array
    {
        $words = preg_split('/[^\p{L}\p{N}\p{M}]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /** A prefix-matching tsquery such as "copper:* & cab:*", or null when the term has no usable words. */
    public static function tsQuery(string $term): ?string
    {
        $words = self::words($term);

        return $words === [] ? null : implode(' & ', array_map(fn (string $word) => $word.':*', $words));
    }

    /**
     * A task reference in the term: ['code' => 'BOR', 'number' => 12], or
     * ['code' => null, 'number' => 12] for a bare number, or null.
     *
     * @return array{code: ?string, number: int}|null
     */
    public static function reference(string $term): ?array
    {
        if (preg_match('/^(?:([\p{L}\p{N}]+)\s*-\s*)?([0-9]{1,9})$/u', $term, $match) !== 1) {
            return null;
        }

        return ['code' => $match[1] === '' ? null : Str::upper($match[1]), 'number' => (int) $match[2]];
    }

    /** @return Collection<int, Project> */
    public static function projects(Organization $organization, string $term): Collection
    {
        if ($term === '') {
            return new Collection;
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        return $organization->projects()
            ->where('projects.organization_id', $organization->getKey())
            ->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('code', 'ilike', $like))
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::PROJECT_LIMIT)
            ->get();
    }

    /** Documents whose title or text holds the term. @return Collection<int, Document> */
    public static function documents(Organization $organization, string $term): Collection
    {
        if ($term === '') {
            return new Collection;
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        return Document::with('project:id,name,code')
            ->where('organization_id', $organization->getKey())
            ->whereHas('project', fn (Builder $query) => $query->whereNull('archived_at'))
            ->where(fn (Builder $query) => $query->where('title', 'ilike', $like)->orWhere('body', 'ilike', $like))
            ->orderByRaw('title ilike ? desc', [$like])->orderByDesc('updated_at')
            ->limit(self::PROJECT_LIMIT)
            ->get(['id', 'project_id', 'title', 'updated_at']);
    }

    /** Tasks matching the term: an exact reference first, then by relevance, then newest. */
    public static function tasks(Organization $organization, string $term, int $perPage = 25): LengthAwarePaginator
    {
        $tsQuery = self::tsQuery($term);
        $reference = self::reference($term);

        // [sql, bindings] of the condition that picks out the referenced task.
        $exact = null;

        if ($reference !== null && $reference['code'] === null) {
            $exact = ['tasks.number = ?', [$reference['number']]];
        } elseif ($reference !== null) {
            $projectId = $organization->projects()->whereRaw('upper(code) = ?', [$reference['code']])->value('id');
            $exact = $projectId === null ? null : ['(tasks.number = ? and tasks.project_id = ?)', [$reference['number'], $projectId]];
        }

        $query = Task::query()
            ->with(['project', 'assignee'])
            ->where('tasks.organization_id', $organization->getKey());

        if ($exact === null && $tsQuery === null) {
            $query->whereRaw('false');
        } else {
            $query->where(function (Builder $match) use ($exact, $tsQuery) {
                if ($exact !== null) {
                    $match->orWhereRaw(...$exact);
                }
                if ($tsQuery !== null) {
                    $match->orWhereRaw("tasks.search @@ to_tsquery('simple', ?)", [$tsQuery]);
                }
            });
        }

        if ($exact !== null) {
            $query->orderByRaw("({$exact[0]}) desc", $exact[1]);
        }
        if ($tsQuery !== null) {
            $query->orderByRaw("ts_rank(tasks.search, to_tsquery('simple', ?)) desc", [$tsQuery]);
        }

        return $query->latest('tasks.created_at')->latest('tasks.id')->paginate($perPage);
    }
}
