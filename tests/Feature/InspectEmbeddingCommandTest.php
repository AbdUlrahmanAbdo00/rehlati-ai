<?php

namespace Tests\Feature;

use App\Contracts\EmbeddingProvider;
use Tests\TestCase;

class InspectEmbeddingCommandTest extends TestCase
{
    public function test_it_prints_a_raw_embedding_preview(): void
    {
        config()->set('ai.embeddings.contract', 'embedding_v1');

        $this->app->instance(EmbeddingProvider::class, new class implements EmbeddingProvider {
            public function embed(string $text, string $requestUuid): array
            {
                return [
                    'embedding' => [0.1234567, -0.2345678, 0.3456789, 0.4567891],
                    'dimension' => 4,
                    'model_name' => 'BAAI/bge-m3',
                    'model_version' => 'bge-m3-v1',
                ];
            }

            public function dimensions(): int
            {
                return 4;
            }

            public function modelName(): string
            {
                return 'BAAI/bge-m3';
            }

            public function modelVersion(): string
            {
                return 'bge-m3-v1';
            }
        });

        $this->artisan('embeddings:inspect', [
            'text' => 'أريد مكان أثري قديم',
        ])
            ->expectsOutputToContain('model_name=BAAI/bge-m3')
            ->expectsOutputToContain('dimensions=4')
            ->expectsOutputToContain('embedding_preview=[')
            ->assertExitCode(0);
    }

    public function test_it_can_print_the_full_embedding_vector(): void
    {
        $this->app->instance(EmbeddingProvider::class, new class implements EmbeddingProvider {
            public function embed(string $text, string $requestUuid): array
            {
                return [
                    'embedding' => [0.1, 0.2, 0.3],
                    'dimension' => 3,
                    'model_name' => 'fake-model',
                    'model_version' => 'v1',
                ];
            }

            public function dimensions(): int
            {
                return 3;
            }

            public function modelName(): string
            {
                return 'fake-model';
            }

            public function modelVersion(): string
            {
                return 'v1';
            }
        });

        $this->artisan('embeddings:inspect', [
            'text' => 'test',
            '--full' => true,
        ])
            ->expectsOutputToContain('embedding=[')
            ->expectsOutputToContain('model_version=v1')
            ->assertExitCode(0);
    }
}
