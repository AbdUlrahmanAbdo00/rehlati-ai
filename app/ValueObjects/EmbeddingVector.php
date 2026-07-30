<?php

namespace App\ValueObjects;

use InvalidArgumentException;
use JsonException;

final class EmbeddingVector
{
    /**
     * @param  array<int, float>  $values
     */
    private function __construct(private readonly array $values) {}

    /**
     * @param  array<int, mixed>  $values
     */
    public static function fromArray(array $values, ?int $dimensions = null): self
    {
        $dimensions ??= (int) config('ai.embeddings.dimensions', 1024);
        if (count($values) !== $dimensions) {
            throw new InvalidArgumentException(
                "Embedding must contain exactly {$dimensions} dimensions."
            );
        }

        $normalized = [];
        foreach ($values as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                throw new InvalidArgumentException('Embedding values must be finite numbers.');
            }

            $normalized[] = (float) $value;
        }

        return new self($normalized);
    }

    /**
     * @throws JsonException
     */
    public static function fromDatabase(string $value, ?int $dimensions = null): self
    {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Stored embedding is not a valid vector.');
        }

        return self::fromArray(array_values($decoded), $dimensions);
    }

    /** @return array<int, float> */
    public function values(): array
    {
        return $this->values;
    }

    public function toJson(): string
    {
        return json_encode($this->values, JSON_THROW_ON_ERROR);
    }

    public function toPgLiteral(): string
    {
        return '['.implode(',', array_map(
            static fn (float $value): string => json_encode(
                $value,
                JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
            ),
            $this->values
        )).']';
    }
}
