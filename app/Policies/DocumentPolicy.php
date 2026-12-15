<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        if ($document->confidentiality > $user->clearance) {
            return false;
        }
        $units = $user->visibleUnitIds();

        return $units === null || in_array($document->org_unit_id, $units, true);
    }

    /** Only drafts can be edited, by their creator or by a supervisor of the unit. */
    public function update(User $user, Document $document): bool
    {
        if (! $document->isDraft() || $document->folder?->isDisposed() || ! $this->view($user, $document) || $user->hasRole('observer')) {
            return false;
        }

        return $document->created_by === $user->id
            || $user->hasRole('admin', 'records_manager')
            || ($user->hasRole('unit_head') && $user->org_unit_id === $document->org_unit_id);
    }

    /** A draft cannot be deleted while its folder is under legal hold. */
    public function delete(User $user, Document $document): bool
    {
        return $this->update($user, $document) && ! $document->folder->isOnHold();
    }

    public function declare(User $user, Document $document): bool
    {
        return $document->isDraft()
            && $this->view($user, $document)
            && $user->hasAbility('documents.declare')
            && ! $document->folder->isClosed()
            && $document->versions()->exists();
    }
}
