<?php

namespace App\Services;

use App\Contracts\OcrEngine;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Capture of files (ISO 15489-1, capturing records): unique storage path,
 * SHA-256 fixity value, preservation-format check, versioning.
 */
class DocumentCapture
{
    public function __construct(private AuditTrail $audit, private OcrEngine $ocr) {}

    public static function disk(): Filesystem
    {
        return Storage::disk(config('edrms.storage_disk'));
    }

    /** Next identifier of the form PREFIX-YYYY-000001. */
    public static function nextIdentifier(): string
    {
        $prefix = config('edrms.identifier_prefix').'-'.now()->format('Y').'-';
        $last = Document::query()->where('identifier', 'like', $prefix.'%')->max('identifier');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    public function addVersion(Document $document, UploadedFile|string $file, ?string $comment = null, ?string $originalName = null): DocumentVersion
    {
        return DB::transaction(function () use ($document, $file, $comment, $originalName) {
            $number = (int) $document->versions()->max('version') + 1;
            $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
            $name = $originalName ?? ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file));
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $stored = sprintf('%s/%s/v%d%s', $document->created_at?->format('Y') ?? now()->format('Y'), $document->uuid, $number, $extension ? '.'.$extension : '');

            $stream = fopen($path, 'rb');
            self::disk()->writeStream($stored, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $version = DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version' => $number,
                'original_name' => $name,
                'stored_path' => $stored,
                'mime_type' => $file instanceof UploadedFile ? $file->getMimeType() : (mime_content_type($path) ?: null),
                'extension' => $extension ?: null,
                'size' => filesize($path),
                'sha256' => hash_file('sha256', $path),
                'preservation_format' => in_array($extension, config('edrms.preservation_formats'), true),
                'comment' => $comment,
                'uploaded_by' => Auth::id(),
            ]);

            $this->audit->record('document.version_added', $document, [
                'version' => $number,
                'file' => $name,
                'sha256' => $version->sha256,
                'size' => $version->size,
                'preservation_format' => $version->preservation_format,
                'ocr_driver' => $this->ocr->name(),
            ]);

            return $version;
        });
    }

    /**
     * Recomputes the SHA-256 of a stored file and compares it with the value
     * captured at upload (PREMIS fixity check).
     */
    public function checkFixity(DocumentVersion $version): bool
    {
        $disk = self::disk();
        $ok = $disk->exists($version->stored_path)
            && hash_equals($version->sha256, hash('sha256', $disk->get($version->stored_path)));

        $version->forceFill(['fixity_checked_at' => now(), 'fixity_ok' => $ok])->save();

        return $ok;
    }

    /** Labels of the mandatory metadata still missing before declaration. */
    public function missingForDeclaration(Document $document): array
    {
        $missing = collect($document->type?->fieldDefinitions() ?? [])
            ->filter(fn ($f) => $f['required'] && blank($document->metadata[$f['key']] ?? null))
            ->pluck('label');
        if (blank($document->document_date)) {
            $missing->push(__('Document date'));
        }

        return $missing->values()->all();
    }

    /** Declares the document as a record: content and metadata are fixed from now on. */
    public function declare(Document $document, \App\Models\User $by): void
    {
        $version = $document->currentVersion;
        $document->forceFill(['status' => Document::RECORD, 'declared_at' => now(), 'declared_by' => $by->id])->save();
        $this->audit->record('document.declared_record', $document, ['version' => $version?->version, 'sha256' => $version?->sha256]);
    }
}
