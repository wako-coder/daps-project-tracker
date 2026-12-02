<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An uploaded task list. Read and run by App\Support\Tasks\TaskImporter. */
class TaskImport extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['mapping', 'date_order'];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'result' => 'array', 'rows' => 'integer', 'created_tasks' => 'integer', 'finished_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
