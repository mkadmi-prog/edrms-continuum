<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;

class DocumentType extends Model
{
    use HasLocalizedName;

    public const FIELD_TYPES = ['text', 'date', 'number', 'textarea'];

    protected $fillable = ['code', 'name_en', 'name_fr', 'name_ar', 'description', 'fields', 'is_active'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'is_active' => 'boolean'];
    }

    /** @return array<int, array{key:string,label:string,type:string,required:bool}> */
    public function fieldDefinitions(): array
    {
        return collect($this->fields ?? [])->map(fn ($f) => [
            'key' => (string) ($f['key'] ?? ''),
            'label' => (string) ($f['label'] ?? $f['key'] ?? ''),
            'type' => in_array($f['type'] ?? 'text', self::FIELD_TYPES, true) ? $f['type'] : 'text',
            'required' => (bool) ($f['required'] ?? false),
        ])->filter(fn ($f) => $f['key'] !== '')->values()->all();
    }
}
