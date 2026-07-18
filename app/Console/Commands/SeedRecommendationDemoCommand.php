<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\RecommendationDemoSeeder;
use Illuminate\Console\Command;

class SeedRecommendationDemoCommand extends Command
{
    protected $signature = 'recommendations:seed-demo';

    protected $description = 'Seed six demo users and behavior scenarios for recommendation evaluation';

    public function handle(): int
    {
        app(RecommendationDemoSeeder::class)->run();

        $users = User::query()
            ->whereIn('email', [
                'history_user@example.com',
                'nature_user@example.com',
                'family_user@example.com',
                'photography_user@example.com',
                'mixed_user@example.com',
                'cold_start_user@example.com',
            ])
            ->get(['name', 'email']);

        $this->info('Recommendation demo users seeded:');
        $users->each(fn ($user) => $this->line("- {$user->email} ({$user->name})"));

        return self::SUCCESS;
    }
}
