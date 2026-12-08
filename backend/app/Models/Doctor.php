<?php

namespace App\Models;

use App\Enums\TenantStatus;
use App\Modules\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Doctor extends Model
{
    use BelongsToTenant, HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'user_id',
        'license_number',
        'phone',
        'bio',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'doctor_specialty')
            ->withPivot('tenant_id');
    }

    /**
     * Syncs specialties on the doctor_specialty pivot while stamping tenant_id.
     *
     * @param  list<int>  $specialtyIds
     */
    public function syncSpecialties(array $specialtyIds): void
    {
        $pivotData = [];

        foreach ($specialtyIds as $specialtyId) {
            $pivotData[(int) $specialtyId] = ['tenant_id' => $this->tenant_id];
        }

        $this->specialties()->sync($pivotData);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function blockedSlots(): HasMany
    {
        return $this->hasMany(BlockedSlot::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('doctors.is_active', true);
    }

    public function scopeActiveTenants(Builder $query): Builder
    {
        return $query->whereHas('tenant', fn (Builder $q) => $q->where('status', TenantStatus::Active->value));
    }
}
