<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Search over documents and records. Choose the driver with EDRMS_SEARCH_DRIVER.
 * 'database' works on any MySQL hosting; a 'meilisearch' driver can replace it
 * later. Every driver must respect the user's access rights.
 */
interface SearchEngine
{
    public function name(): string;

    /** @param array<string,mixed> $filters */
    public function search(User $user, ?string $query, array $filters = [], int $perPage = 25): LengthAwarePaginator;
}
