<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A file kept on the attachments disk (config tracker.attachments_disk), never in a public folder. */
class Attachment extends Model
{
    use BelongsToOrganization;

    // Every column is set by the upload code, none from request input.
    protected $guarded = [];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
