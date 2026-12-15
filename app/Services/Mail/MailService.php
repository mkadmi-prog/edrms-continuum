<?php

namespace App\Services\Mail;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Models\MailItem;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mail register (M5). Registration gives a unique number and date
 * (ISO 15489-1 §9.3, registration); routing, handling and filing are
 * traced; the scanned letter becomes a document of the folder of the matter
 * (executive regulation of law 60/2007, articles 8 and 9).
 */
class MailService
{
    public function __construct(private AuditTrail $audit, private DocumentCapture $capture) {}

    public function registerIncoming(array $data, ?UploadedFile $file, User $by): MailItem
    {
        return DB::transaction(function () use ($data, $file, $by) {
            $mail = new MailItem(\Illuminate\Support\Arr::only($data, (new MailItem)->getFillable()) + ['direction' => MailItem::IN, 'status' => 'registered', 'created_by' => $by->id]);
            $mail->received_on ??= now()->toDateString();
            $mail->due_on ??= MailItem::defaultDueOn($mail->priority ?? 'normal', $mail->received_on);
            $mail->assignNumber();
            $mail->save();
            if ($file) {
                $this->storeAttachment($mail, $file);
            }
            $this->audit->record('mail.registered', $mail, [
                'number' => $mail->number, 'correspondent' => $mail->correspondent, 'sha256' => $mail->attachment_sha256,
            ], $mail->label());
            if ($mail->org_unit_id) {
                $this->route($mail, $by, (int) $mail->org_unit_id, $data['assigned_to'] ?? null, $data['instruction'] ?? 'action', $data['routing_comment'] ?? null);
            }

            return $mail;
        });
    }

    /** Outgoing mail prepared by a unit; the mail office gives the number when it dispatches it. */
    public function prepareOutgoing(array $data, ?UploadedFile $file, User $by): MailItem
    {
        return DB::transaction(function () use ($data, $file, $by) {
            $mail = MailItem::query()->create(\Illuminate\Support\Arr::only($data, (new MailItem)->getFillable()) + ['direction' => MailItem::OUT, 'status' => 'pending', 'created_by' => $by->id]);
            if ($file) {
                $this->storeAttachment($mail, $file);
            }
            $this->audit->record('mail.outgoing_prepared', $mail, ['subject' => $mail->subject, 'reply_to' => $mail->replyTo?->number], $mail->label());

            return $mail;
        });
    }

    public function dispatch(MailItem $mail, User $by): void
    {
        if ($mail->direction !== MailItem::OUT || $mail->status !== 'pending') {
            throw ValidationException::withMessages(['mail' => __('Only pending outgoing mail can be dispatched.')]);
        }
        DB::transaction(function () use ($mail) {
            $mail->assignNumber();
            $mail->forceFill(['status' => 'sent', 'sent_on' => now()->toDateString()])->save();
            $this->audit->record('mail.dispatched', $mail, ['number' => $mail->number, 'correspondent' => $mail->correspondent], $mail->label());
            if ($mail->replyTo && $mail->replyTo->isOpen()) {
                $mail->replyTo->forceFill(['status' => 'answered', 'closed_at' => now()])->save();
                $this->audit->record('mail.answered', $mail->replyTo, ['reply' => $mail->number], $mail->replyTo->label());
            }
        });
    }

    public function route(MailItem $mail, User $by, int $unitId, ?int $userId, string $instruction, ?string $comment): void
    {
        if (! $mail->isOpen()) {
            throw ValidationException::withMessages(['mail' => __('This mail is no longer open.')]);
        }
        $mail->routings()->create([
            'from_user_id' => $by->id, 'to_org_unit_id' => $unitId, 'to_user_id' => $userId,
            'instruction' => $instruction, 'comment' => $comment,
        ]);
        $mail->forceFill(['org_unit_id' => $unitId, 'assigned_to' => $userId, 'status' => $userId ? 'in_progress' : 'assigned'])->save();
        $this->audit->record('mail.routed', $mail, ['unit' => $mail->orgUnit?->code, 'user' => $mail->assignee?->email, 'instruction' => $instruction], $mail->label());
    }

    public function takeCharge(MailItem $mail, User $by): void
    {
        if (! $mail->isOpen() || ! $mail->isIncoming()) {
            throw ValidationException::withMessages(['mail' => __('This mail is no longer open.')]);
        }
        $mail->forceFill(['assigned_to' => $by->id, 'status' => 'in_progress'])->save();
        $this->audit->record('mail.taken_in_charge', $mail, [], $mail->label());
    }

    public function close(MailItem $mail, string $note): void
    {
        if (! $mail->isOpen()) {
            throw ValidationException::withMessages(['mail' => __('This mail is no longer open.')]);
        }
        $status = $mail->isIncoming() ? 'closed' : 'cancelled';
        $mail->forceFill(['status' => $status, 'closed_at' => now(), 'closing_note' => $note])->save();
        $this->audit->record('mail.'.$status, $mail, ['note' => $note], $mail->label());
    }

    /**
     * Files the mail in the folder of its matter: the scanned letter becomes a
     * draft document of the folder, which the unit can then declare.
     */
    public function file(MailItem $mail, Folder $folder, User $by): ?Document
    {
        if ($folder->isClosed() || $folder->isDisposed()) {
            throw ValidationException::withMessages(['folder_id' => __('Mail can only be filed in an open folder.')]);
        }

        return DB::transaction(function () use ($mail, $folder, $by) {
            $document = null;
            if ($mail->attachment_path && ! $mail->document_id) {
                $type = DocumentType::query()->where('code', 'LET')->first();
                $document = Document::query()->create([
                    'uuid' => (string) Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(),
                    'title' => $mail->subject, 'description' => $mail->summary,
                    'folder_id' => $folder->id, 'document_type_id' => $type?->id, 'org_unit_id' => $folder->org_unit_id,
                    'created_by' => $by->id, 'author' => $mail->isIncoming() ? $mail->correspondent : $by->name,
                    'document_date' => $mail->letter_date, 'confidentiality' => max($mail->confidentiality, $folder->confidentiality),
                    'metadata' => array_filter([
                        'sender' => $mail->isIncoming() ? $mail->correspondent : $mail->orgUnit?->name_en,
                        'recipient' => $mail->isIncoming() ? $mail->orgUnit?->name_en : $mail->correspondent,
                        'reference' => $mail->correspondent_reference ?: $mail->number,
                    ]),
                ]);
                $this->audit->record('document.captured', $document, ['from_mail' => $mail->number, 'folder' => $folder->reference]);
                $tmp = tempnam(sys_get_temp_dir(), 'mail');
                file_put_contents($tmp, DocumentCapture::disk()->get($mail->attachment_path));
                $this->capture->addVersion($document, $tmp, __('Registered mail :n', ['n' => $mail->number]), $mail->attachment_name);
                @unlink($tmp);
            }
            $mail->forceFill([
                'folder_id' => $folder->id, 'classification_node_id' => $folder->classification_node_id,
                'document_id' => $document?->id ?? $mail->document_id,
            ])->save();
            $this->audit->record('mail.filed', $mail, ['folder' => $folder->reference, 'document' => $document?->identifier], $mail->label());

            return $document;
        });
    }

    private function storeAttachment(MailItem $mail, UploadedFile $file): void
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = 'mail/'.now()->format('Y').'/'.Str::uuid().($extension ? '.'.$extension : '');
        $stream = fopen($file->getRealPath(), 'rb');
        DocumentCapture::disk()->writeStream($path, $stream);
        is_resource($stream) && fclose($stream);
        $mail->forceFill([
            'attachment_path' => $path, 'attachment_name' => $file->getClientOriginalName(), 'attachment_mime' => $file->getMimeType(),
            'attachment_size' => $file->getSize(), 'attachment_sha256' => hash_file('sha256', $file->getRealPath()),
        ])->save();
    }
}
