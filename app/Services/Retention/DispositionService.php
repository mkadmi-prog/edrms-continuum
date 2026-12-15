<?php

namespace App\Services\Retention;

use App\Models\DispositionBatch;
use App\Models\DispositionItem;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

/**
 * Disposition (ISO 15489-1 §9.9; MoReq2010 disposal; Omani law 60/2007:
 * no destruction without the approval of the archives authority).
 *
 * draft -> submitted -> approved (by another person, with the authority's
 * reference) -> executed. A folder under legal hold can never be disposed of.
 * Destruction removes the files and keeps a metadata stub (who, what, when,
 * under which authority): the evidence that the destruction was lawful.
 */
class DispositionService
{
    public function __construct(private AuditTrail $audit, private RetentionCalculator $calculator) {}

    /** Reasons why a folder may not enter the batch, or null if it may. */
    public function ineligibility(DispositionBatch $batch, Folder $folder): ?string
    {
        if ($folder->isDisposed()) {
            return __('Already disposed of.');
        }
        if (! $folder->isClosed()) {
            return __('The folder is still open.');
        }
        if ($folder->isOnHold()) {
            return __('The folder is under legal hold.');
        }
        if (! in_array($folder->disposition_action, $batch->acceptedActions(), true)) {
            return __('Its retention rule does not lead to this action.');
        }
        if (! $folder->disposition_due_on || $folder->disposition_due_on->isFuture()) {
            return __('Its retention period has not expired.');
        }
        $other = DispositionItem::query()->where('folder_id', $folder->id)
            ->whereHas('batch', fn ($q) => $q->whereIn('status', ['draft', 'submitted', 'approved']))
            ->where('disposition_batch_id', '!=', $batch->id)->exists();

        return $other ? __('The folder is already in another list.') : null;
    }

    public function addFolders(DispositionBatch $batch, array $folderIds): array
    {
        $this->requireStatus($batch, 'draft');
        $added = [];
        $refused = [];
        foreach (Folder::query()->whereIn('id', $folderIds)->get() as $folder) {
            if ($batch->items()->where('folder_id', $folder->id)->exists()) {
                continue;
            }
            if ($reason = $this->ineligibility($batch, $folder)) {
                $refused[$folder->reference] = $reason;

                continue;
            }
            $batch->items()->create(['folder_id' => $folder->id]);
            $added[] = $folder->reference;
        }
        if ($added) {
            $this->audit->record('disposition.folders_added', $batch, ['folders' => $added], $batch->reference);
        }

        return ['added' => $added, 'refused' => $refused];
    }

    public function removeItem(DispositionBatch $batch, DispositionItem $item): void
    {
        $this->requireStatus($batch, 'draft');
        $reference = $item->folder->reference;
        $item->delete();
        $this->audit->record('disposition.folder_removed', $batch, ['folder' => $reference], $batch->reference);
    }

    public function submit(DispositionBatch $batch, User $user): void
    {
        $this->requireStatus($batch, 'draft');
        if (! $batch->items()->exists()) {
            throw ValidationException::withMessages(['batch' => __('The list is empty.')]);
        }
        $batch->forceFill(['status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now(), 'rejection_reason' => null])->save();
        $this->audit->record('disposition.submitted', $batch, ['folders' => $batch->items()->count()], $batch->reference);
    }

    public function approve(DispositionBatch $batch, User $user, ?string $authorityReference): void
    {
        $this->requireStatus($batch, 'submitted');
        if ($batch->submitted_by === $user->id || $batch->created_by === $user->id) {
            throw ValidationException::withMessages(['batch' => __('Separation of duties: the person who prepared the list cannot approve it.')]);
        }
        if ($batch->type === DispositionBatch::DESTRUCTION && ! $authorityReference) {
            throw ValidationException::withMessages(['authority_reference' => __('Destruction needs the reference of the archives authority\'s approval.')]);
        }
        $this->checkHolds($batch);
        $batch->forceFill(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'authority_reference' => $authorityReference])->save();
        $this->audit->record('disposition.approved', $batch, ['authority_reference' => $authorityReference], $batch->reference);
    }

    public function reject(DispositionBatch $batch, User $user, string $reason): void
    {
        $this->requireStatus($batch, 'submitted');
        $batch->forceFill(['status' => 'draft', 'rejection_reason' => $reason, 'submitted_at' => null, 'submitted_by' => null])->save();
        $this->audit->record('disposition.rejected', $batch, ['reason' => $reason], $batch->reference);
    }

    public function cancel(DispositionBatch $batch): void
    {
        if (! in_array($batch->status, ['draft', 'submitted', 'approved'], true)) {
            throw ValidationException::withMessages(['batch' => __('This list can no longer be cancelled.')]);
        }
        $batch->forceFill(['status' => 'cancelled'])->save();
        $this->audit->record('disposition.cancelled', $batch, [], $batch->reference);
    }

    public function execute(DispositionBatch $batch, User $user): void
    {
        $this->requireStatus($batch, 'approved');
        $this->checkHolds($batch);
        $batch->load('items.folder.documents.versions', 'items.folder.classification', 'items.folder.orgUnit');

        if ($batch->type === DispositionBatch::TRANSFER) {
            [$path, $sha] = $this->buildPackage($batch);
            $batch->forceFill(['package_path' => $path, 'package_sha256' => $sha]);
        }

        DB::transaction(function () use ($batch, $user) {
            foreach ($batch->items as $item) {
                $folder = $item->folder;
                $item->forceFill(['snapshot' => $this->snapshot($folder)])->save();
                $batch->type === DispositionBatch::DESTRUCTION ? $this->destroyFolder($folder, $batch) : $this->transferFolder($folder, $batch);
            }
            $batch->forceFill(['status' => 'executed', 'executed_by' => $user->id, 'executed_at' => now()])->save();
            $batch->forceFill(['certificate_sha256' => hash('sha256', json_encode($this->certificateData($batch), JSON_UNESCAPED_UNICODE))])->save();
        });

        $this->audit->record('disposition.executed', $batch, [
            'type' => $batch->type, 'folders' => $batch->items->count(),
            'certificate_sha256' => $batch->certificate_sha256, 'package_sha256' => $batch->package_sha256,
        ], $batch->reference);
    }

    /** Data printed on the destruction certificate or transfer slip. */
    public function certificateData(DispositionBatch $batch): array
    {
        return [
            'reference' => $batch->reference,
            'type' => $batch->type,
            'authority_reference' => $batch->authority_reference,
            'approved_by' => $batch->approver?->name,
            'approved_at' => $batch->approved_at?->toIso8601String(),
            'executed_by' => $batch->executor?->name,
            'executed_at' => $batch->executed_at?->toIso8601String(),
            'package_sha256' => $batch->package_sha256,
            'folders' => $batch->items->map(fn ($i) => $i->snapshot ?? $this->snapshot($i->folder))->values()->all(),
        ];
    }

    private function snapshot(Folder $folder): array
    {
        $rule = $folder->classification?->effectiveRule();

        return [
            'reference' => $folder->reference,
            'title' => $folder->title,
            'heading' => $folder->classification?->label(),
            'unit' => $folder->orgUnit?->code,
            'opened_on' => $folder->opened_on?->toDateString(),
            'closed_on' => $folder->closed_on?->toDateString(),
            'rule' => $rule?->rule_number,
            'due_on' => $folder->disposition_due_on?->toDateString(),
            'documents' => $folder->documents->map(fn (Document $d) => [
                'identifier' => $d->identifier,
                'title' => $d->title,
                'status' => $d->status,
                'versions' => $d->versions->map(fn ($v) => ['v' => $v->version, 'sha256' => $v->sha256, 'size' => $v->size])->all(),
            ])->all(),
        ];
    }

    /**
     * Privileged path: the only place where record content is removed.
     * Model guards are bypassed on purpose, and every step is in the audit trail.
     */
    private function destroyFolder(Folder $folder, DispositionBatch $batch): void
    {
        $disk = DocumentCapture::disk();
        foreach ($folder->documents as $document) {
            foreach ($document->versions as $version) {
                if ($version->stored_path && $disk->exists($version->stored_path)) {
                    $disk->delete($version->stored_path);
                }
            }
            DB::table('document_versions')->where('document_id', $document->id)->update(['destroyed_at' => now()]);
            DB::table('documents')->where('id', $document->id)->update(['status' => 'destroyed', 'updated_at' => now()]);
        }
        $folder->forceFill(['disposition_status' => 'destroyed', 'disposed_at' => now(), 'disposition_batch_id' => $batch->id])->saveQuietly();
        $this->audit->record('folder.destroyed', $folder, ['batch' => $batch->reference, 'documents' => $folder->documents->count(), 'authority_reference' => $batch->authority_reference]);
    }

    private function transferFolder(Folder $folder, DispositionBatch $batch): void
    {
        $folder->forceFill(['disposition_status' => 'transferred', 'disposed_at' => now(), 'disposition_batch_id' => $batch->id])->saveQuietly();
        $this->audit->record('folder.transferred', $folder, ['batch' => $batch->reference, 'documents' => $folder->documents->count()]);
    }

    /**
     * Submission information package (OAIS, ISO 14721): files, metadata and a
     * manifest of SHA-256 values, in one ZIP kept on the records disk.
     *
     * @return array{0: string, 1: string}
     */
    private function buildPackage(DispositionBatch $batch): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to build a transfer package.');
        }
        $disk = DocumentCapture::disk();
        $tmp = tempnam(sys_get_temp_dir(), 'sip');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $manifest = [];
        $folders = [];
        foreach ($batch->items as $item) {
            $folder = $item->folder;
            $dir = preg_replace('/[^A-Za-z0-9._-]+/', '_', $folder->reference);
            $folders[] = $this->snapshot($folder);
            foreach ($folder->documents as $document) {
                foreach ($document->versions as $version) {
                    if (! $disk->exists($version->stored_path)) {
                        continue;
                    }
                    $name = sprintf('content/%s/%s/v%d%s', $dir, $document->identifier, $version->version, $version->extension ? '.'.$version->extension : '');
                    $zip->addFromString($name, $disk->get($version->stored_path));
                    $manifest[] = $version->sha256.'  '.$name;
                }
            }
        }
        $zip->addFromString('metadata.json', json_encode([
            'package' => $batch->reference,
            'producer' => \App\Models\Setting::get('organisation_name'),
            'created_at' => now()->toIso8601String(),
            'standard' => 'OAIS (ISO 14721) submission information package',
            'folders' => $folders,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('manifest-sha256.txt', implode("\n", $manifest)."\n");
        $zip->close();

        $path = 'transfers/'.$batch->reference.'.zip';
        $stream = fopen($tmp, 'rb');
        $disk->writeStream($path, $stream);
        is_resource($stream) && fclose($stream);
        $sha = hash_file('sha256', $tmp);
        @unlink($tmp);

        return [$path, $sha];
    }

    private function checkHolds(DispositionBatch $batch): void
    {
        $held = $batch->items()->whereHas('folder.holds', fn ($q) => $q->whereNull('released_at'))->with('folder')->get();
        if ($held->isNotEmpty()) {
            throw ValidationException::withMessages(['batch' => __('Folders under legal hold: :list. Remove them from the list.', ['list' => $held->pluck('folder.reference')->implode(', ')])]);
        }
    }

    private function requireStatus(DispositionBatch $batch, string $status): void
    {
        if ($batch->status !== $status) {
            throw ValidationException::withMessages(['batch' => __('This action is not possible at this stage of the list.')]);
        }
    }
}
