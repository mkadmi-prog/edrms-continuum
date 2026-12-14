<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'job_title', 'org_unit_id',
        'clearance', 'is_active', 'locale',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'clearance' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** @var array<int,string>|null */
    protected ?array $roleKeysCache = null;

    public function roleKeys(): array
    {
        return $this->roleKeysCache ??= $this->roles->pluck('key')->all();
    }

    public function hasRole(string ...$keys): bool
    {
        return (bool) array_intersect($keys, $this->roleKeys());
    }

    /** Whether one of the user's roles grants an ability from config/edrms.php. */
    public function hasAbility(string $ability): bool
    {
        $roles = config('edrms.abilities')[$ability] ?? [];

        return (bool) array_intersect($roles, $this->roleKeys());
    }

    /**
     * Units whose documents the user may see: his or her unit and its sub-units,
     * or every unit for roles with a transversal view.
     *
     * @return array<int,int>|null null means "all units"
     */
    public function visibleUnitIds(): ?array
    {
        if ($this->hasAbility('documents.view_all_units') || $this->hasRole('observer')) {
            return null;
        }
        if (! $this->org_unit_id) {
            return [];
        }

        return OrgUnit::descendantIdsOf($this->org_unit_id);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
