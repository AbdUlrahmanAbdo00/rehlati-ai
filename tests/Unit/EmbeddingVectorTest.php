<?php

namespace Tests\Unit;

use App\ValueObjects\EmbeddingVector;
use InvalidArgumentException;
use Tests\TestCase;

class EmbeddingVectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai.embeddings.dimensions', 3);
    }

    public function test_it_converts_finite_values_to_postgres_literal(): void
    {
        $vector = EmbeddingVector::fromArray([0.1, 0.2, -0.3]);

        $this->assertSame([0.1, 0.2, -0.3], $vector->values());
        $this->assertSame('[0.1,0.2,-0.3]', $vector->toPgLiteral());
    }

    public function test_it_rejects_wrong_dimension(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EmbeddingVector::fromArray([0.1, 0.2]);
    }

    public function test_it_rejects_non_finite_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EmbeddingVector::fromArray([0.1, INF, 0.3]);
    }
}
