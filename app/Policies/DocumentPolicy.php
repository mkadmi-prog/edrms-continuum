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
        if ($units === null || in_array($document->org_unit_id, $units, true)) {
            return true;
        }

        // Whoever has (or had) a step in the approval circuit of the document may read it.
        return \App\Models\WorkflowTask::query()
            ->whereHas('instance', fn ($q) => $q->where('document_id', $document->id))
            ->where(fn ($q) => $q->where('completed_by', $user->id)->orWhereIn('id', \App\Models\WorkflowTask::query()->for($user)->select('id')))
            ->exists();
    }

    /** Only drafts can be edited, by their creator or by a supervisor of the unit. */
    public function update(User $user, Document $document): bool
    {
        if (! $document->isDraft() || $document->folder?->isDisposed() || $document->hasRunningWorkflow() || ! $this->view($user, $document) || $user->hasRole('observer')) {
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
            && ! $document->hasRunningWorkflow()
            && $this->view($user, $document)
            && $user->hasAbility('documents.declare')
            && ! $document->folder->isClosed()
            && $document->versions()->exists();
    }
}
