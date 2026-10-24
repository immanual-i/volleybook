<?php

namespace Database\Seeders;

use App\Models\Group;
use Illuminate\Database\Seeder;

class DefaultGroupSeeder extends Seeder
{
    public function run(): void
    {
        Group::firstOrCreate(['slug' => config('volleyhub.default_group_slug')], [
            'name' => 'VolleyHub Volleyball Club',
            'description' => 'Our private volleyball community. Good games start with good people.',
            'timezone' => 'Europe/London',
            'is_active' => true,
        ]);
    }
}
