<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface PlaceSemanticSearch
{
    public function search(string $query, int $limit = 20, array $filters = []): Collection;
}
