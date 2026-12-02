<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Billing\Billing;
use App\Support\Tenant;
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
        // Every organization starts with the standard budget categories.
        // ... and a trial of the paid plan.
        static::created(fn (self $organization) => Tenant::run($organization, function () use ($organization) {
            BudgetCategory::createDefaultsFor($organization);
            Billing::startTrial($organization);
        }));

        static::creating(function (self $organization) {
            $organization->slug ??= (Str::slug($organization->name) ?: 'org').'-'.Str::lower(Str::random(6));
        });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role', 'hourly_rate_santim', 'weekly_capacity_minutes')->withTimestamps();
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

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('id');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function budgetCategories(): HasMany
    {
        return $this->hasMany(BudgetCategory::class)->orderBy('position')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function reportExports(): HasMany
    {
        return $this->hasMany(ReportExport::class);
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
