<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([AccessControlSeeder::class, ...$this->permissionSeeders()]);
    }

    /**
     * Every `{Name}PermissionSeeder` in this folder, so a feature's permissions are seeded as soon
     * as its seeder exists.
     *
     * @return list<class-string<Seeder>>
     */
    private function permissionSeeders(): array
    {
        $seeders = array_map(
            fn (string $file): string => __NAMESPACE__.'\\'.basename($file, '.php'),
            glob(__DIR__.'/*PermissionSeeder.php') ?: [],
        );

        return array_values(array_filter($seeders, fn (string $seeder): bool => is_subclass_of($seeder, Seeder::class)));
    }
}
