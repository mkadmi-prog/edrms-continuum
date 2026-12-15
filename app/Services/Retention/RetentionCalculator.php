<?php

namespace App\Services\Retention;

use App\Models\ClassificationNode;
use App\Models\Folder;

/**
 * Applies the retention schedule to folders: stores the end of the active
 * period, the disposition date and the final action, so that lists of
 * folders "due for disposition" can be queried.
 */
class RetentionCalculator
{
    public function refresh(Folder $folder): Folder
    {
        if ($folder->disposition_status) {
            return $folder;
        }
        $rule = $folder->classification?->effectiveRule();
        $dates = $rule ? $rule->datesFor($folder) : ['active_until' => null, 'due_on' => null];
        $folder->forceFill([
            'disposition_action' => $rule?->final_disposition,
            'active_until' => $dates['active_until']?->toDateString(),
            'disposition_due_on' => $dates['due_on']?->toDateString(),
        ]);
        if ($folder->isDirty()) {
            $folder->saveQuietly();
        }

        return $folder;
    }

    /** Recomputes every folder of a heading and of the headings below it. */
    public function refreshBranch(ClassificationNode $node): int
    {
        $count = 0;
        Folder::query()->whereIn('classification_node_id', $node->branchIds())->whereNull('disposition_status')
            ->with('classification.retentionRule')->chunkById(200, function ($folders) use (&$count) {
                foreach ($folders as $folder) {
                    $this->refresh($folder);
                    $count++;
                }
            });

        return $count;
    }

    public function refreshAll(): int
    {
        $count = 0;
        Folder::query()->whereNull('disposition_status')->with('classification.retentionRule')
            ->chunkById(200, function ($folders) use (&$count) {
                foreach ($folders as $folder) {
                    $this->refresh($folder);
                    $count++;
                }
            });

        return $count;
    }
}
