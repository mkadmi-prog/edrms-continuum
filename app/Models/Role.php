<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = ['key', 'name', 'description'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Abilities granted to this role (from config/edrms.php). */
    public function abilities(): array
    {
        return collect(config('edrms.abilities'))
            ->filter(fn ($roles) => in_array($this->key, $roles, true))
            ->keys()
            ->all();
    }
}
