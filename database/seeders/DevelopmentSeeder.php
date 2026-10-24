<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo accounts may only be seeded locally or in testing.');
        }

        if (User::where('email', 'player@volleyhub.test')->exists()) {
            $this->command?->info('The development player already exists; its password was not changed.');

            return;
        }

        $password = Str::password(20);

        User::factory()->create([
            'name' => 'Alex Morgan',
            'email' => 'player@volleyhub.test',
            'password' => $password,
        ]);

        $this->command?->info('Development player: player@volleyhub.test');
        $this->command?->info('Generated local password: '.$password);
    }
}
