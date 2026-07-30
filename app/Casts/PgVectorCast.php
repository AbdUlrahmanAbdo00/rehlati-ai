<?php

namespace App\Casts;

use App\ValueObjects\EmbeddingVector;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class PgVectorCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        return EmbeddingVector::fromDatabase((string) $value)->values();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            throw new InvalidArgumentException('Embedding must be provided as an array.');
        }

        $vector = EmbeddingVector::fromArray(array_values($value));

        return $model->getConnection()->getDriverName() === 'pgsql'
            ? $vector->toPgLiteral()
            : $vector->toJson();
    }
}
