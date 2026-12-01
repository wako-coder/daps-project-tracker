<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'currency', 'timezone', 'locale'];

    protected static function booted(): void
    {
        // A stable, readable handle for the organization; unique by construction.
        static::creating(function (self $organization) {
            $organization->slug ??= (Str::slug($organization->name) ?: 'org').'-'.Str::lower(Str::random(6));
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** Pending email invitations. */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    public function savedFilters(): HasMany
    {
        return $this->hasMany(SavedFilter::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class);
    }

    public function owner(): ?User
    {
        return $this->users()->wherePivot('role', Role::Owner->value)->first();
    }

    /** People who can manage the organization: the owner and the admins. */
    public function managerCount(): int
    {
        return $this->users()->wherePivotIn('role', [Role::Owner->value, Role::Admin->value])->count();
    }
}
