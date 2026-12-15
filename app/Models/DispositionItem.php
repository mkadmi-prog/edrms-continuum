<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispositionItem extends Model
{
    protected $fillable = ['disposition_batch_id', 'folder_id', 'snapshot', 'note'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(DispositionBatch::class, 'disposition_batch_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }
}
