<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LabelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Label extends Model
{
    /** @use HasFactory<LabelFactory> */
    use BelongsToOrganization, HasFactory;

    // organization_id is set only by creating through $organization->labels().
    protected $fillable = ['name', 'color'];
}
