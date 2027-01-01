---
paths:
    - 'database/seeders/**'
---

# Seeders

## Seed protected access-control defaults safely

`AccessControlSeeder` only reads the super-admin credentials and calls `App\Actions\AccessControl\BootstrapAccessControlAction`, which creates the missing protected records with the fixed `web` guard and keeps additional assignments. No seeder writes `is_protected`: it is set when bootstrap creates a record and never changes, so a protected record is never renamed, unprotected, or deleted by a seeder. Seeders go through the same model guards as every other caller.

## Let feature seeders own product permissions

Each feature seeds its own permissions alongside its other defaults, and grants them to the protected super-admin role there. Feature permissions do not belong in `SystemPermission` and are not protected unless they are genuinely required to administer access control and prevent a permission deadlock.

## Seed defaults only when creating

A seeder sets a default value, such as a role description, only on the record it just created (`wasRecentlyCreated`), so re-running it never overwrites what an admin has since edited. A seeder reaches guarded models only through their Eloquent models, and the guards apply to it like any other caller.

## Ship a migration that runs a new permission's seeder

Production runs migrations on every deploy but never the seeders, so a permission that only a seeder creates never reaches it. When a feature adds a permission, also add a migration (`php artisan make:migration seed_{feature}_permissions`) whose `up()` runs the feature's seeder with `Artisan::call('db:seed', ['--class' => {Feature}Seeder::class, '--force' => true])`, but only when the `SystemRole::SuperAdmin` role already exists on the `web` guard. A database without it is not set up yet (tests, fresh installs) and gets the permission when it is seeded. `down()` is empty: an admin may have granted the permission to other roles since. The seeder must stay safe to run again (see "Seed defaults only when creating"), so the migration never overwrites an admin's changes. Give the migration a test that it creates the permission on a set-up database and does nothing on an empty one. For a feature's first permissions, `php artisan make:feature-permissions {Feature} 'manage ... resource'` writes the enum, the seeder, the migration, and that test. `DatabaseSeeder` runs every `{Name}PermissionSeeder` in its folder by itself.
