<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A model of approval circuit. Each step names who acts:
 *  - "unit_head": the head of the unit of the document;
 *  - "unit_head:CODE": the head of a given unit (e.g. DG for the signature);
 *  - "role:KEY": anyone holding that role (e.g. role:records_manager).
 */
class WorkflowTemplate extends Model
{
    use HasLocalizedName;

    public const ACTIONS = ['review', 'approve', 'sign'];

    protected $fillable = ['code', 'name_en', 'name_fr', 'name_ar', 'description', 'steps', 'declare_on_completion', 'outgoing_on_completion', 'is_active'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'declare_on_completion' => 'boolean', 'outgoing_on_completion' => 'boolean', 'is_active' => 'boolean'];
    }

    public function instances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class);
    }

    public function stepName(int $i): string
    {
        $step = $this->steps[$i] ?? [];
        $locale = app()->getLocale();

        return $step['name_'.$locale] ?? $step['name_en'] ?? ('#'.($i + 1));
    }
}
