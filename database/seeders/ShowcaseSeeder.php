<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Demo\SampleCompany;
use Illuminate\Database\Seeder;

/**
 * The construction company in the pictures on the public page
 * (public/images/landing, taken by bin/landing-pictures.mjs). The company
 * itself is App\Support\Demo\SampleCompany; this seeder only adds people who
 * can log in. Never for production: it uses a fixed, public password.
 *
 *   showcase@hojiko.test / Browser-Test-Pass-2026
 */
class ShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('The showcase data is never seeded in production.');
        }

        $person = fn (string $name, string $email) => User::forceCreate(['name' => $name, 'email' => $email, 'password' => BrowserTestSeeder::PASSWORD, 'email_verified_at' => now(), 'tour_completed_at' => now()]);

        SampleCompany::build(
            $person('Selam Tesfaye', 'showcase@hojiko.test'),
            $person('Dawit Bekele', 'dawit@hojiko.test'),
            $person('Chaltu Abdi', 'chaltu@hojiko.test'),
        );

        $this->command?->info('Showcase data created.');
    }
}
