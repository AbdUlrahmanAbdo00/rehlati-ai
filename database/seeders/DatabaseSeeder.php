<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $autoRefresh = config('ai.embeddings.auto_refresh');
        config()->set('ai.embeddings.auto_refresh', false);

        try {
            $this->call([
                UserSeeder::class,
                PlacesSeeder::class,
            ]);
        } finally {
            config()->set('ai.embeddings.auto_refresh', $autoRefresh);
        }
    }
}
