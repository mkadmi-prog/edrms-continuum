<?php

namespace App\Services\Search;

use App\Contracts\SearchEngine;
use App\Models\Document;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class DatabaseSearchEngine implements SearchEngine
{
    public function name(): string
    {
        return 'database';
    }

    public function search(User $user, ?string $query, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $builder = Document::query()
            ->visibleTo($user)
            ->with(['folder', 'orgUnit', 'type', 'currentVersion']);

        if ($query = trim((string) $query)) {
            $builder->where(function ($q) use ($query) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $query).'%';
                $q->where('title', 'like', $like)
                    ->orWhere('identifier', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('keywords', 'like', $like)
                    ->orWhere('author', 'like', $like);
            });
        }

        foreach (['status', 'org_unit_id', 'document_type_id', 'folder_id'] as $field) {
            if (! empty($filters[$field])) {
                $builder->where($field, $filters[$field]);
            }
        }

        if (! empty($filters['classification_node_id'])) {
            $builder->whereHas('folder', fn ($q) => $q->where('classification_node_id', $filters['classification_node_id']));
        }

        return $builder->latest('id')->paginate($perPage)->withQueryString();
    }
}
