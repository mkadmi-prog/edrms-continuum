<?php

namespace App\Models;

use App\Exceptions\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    /** Columns an integrity check may update, even on a record. */
    private const FIXITY_COLUMNS = ['fixity_checked_at', 'fixity_ok', 'updated_at'];

    protected $fillable = [
        'document_id', 'version', 'original_name', 'stored_path', 'mime_type',
        'extension', 'size', 'sha256', 'preservation_format', 'comment', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'preservation_format' => 'boolean',
            'fixity_ok' => 'boolean',
            'fixity_checked_at' => 'datetime',
            'destroyed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DocumentVersion $version) {
            if ($version->document()->value('status') !== Document::DRAFT) {
                throw new RecordLockedException('A declared record cannot receive a new version.');
            }
        });

        static::updating(function (DocumentVersion $version) {
            $changed = array_keys($version->getDirty());
            if (array_diff($changed, self::FIXITY_COLUMNS) && $version->document()->value('status') === Document::RECORD) {
                throw new RecordLockedException;
            }
        });

        static::deleting(function (DocumentVersion $version) {
            if ($version->document()->value('status') === Document::RECORD) {
                throw new RecordLockedException;
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function humanSize(): string
    {
        $size = $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024) {
                return round($size, 1).' '.$unit;
            }
            $size /= 1024;
        }

        return round($size, 1).' TB';
    }
}
