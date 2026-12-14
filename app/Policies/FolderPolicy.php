<?php

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;

class FolderPolicy
{
    public function view(User $user, Folder $folder): bool
    {
        if ($folder->confidentiality > $user->clearance) {
            return false;
        }
        $units = $user->visibleUnitIds();

        return $units === null || in_array($folder->org_unit_id, $units, true);
    }

    /** A closed folder, or a folder under a closed heading, accepts no new document. */
    public function addDocument(User $user, Folder $folder): bool
    {
        return $this->view($user, $folder)
            && ! $folder->isClosed()
            && ! $folder->classification->isClosed()
            && $user->hasAbility('documents.create');
    }

    public function close(User $user, Folder $folder): bool
    {
        return $this->view($user, $folder) && ! $folder->isClosed() && $user->hasAbility('folders.close');
    }
}
