<?php

use App\Enums\SystemPermission;
use App\Models\Role;
use Inertia\Testing\AssertableInertia;

it('sends a page past the end of a list to the last one, keeping the search', function () {
    Role::factory()->count(26)->sequence(fn ($sequence) => ['name' => "Helper {$sequence->index}"])->create();
    $this->actingAs(userWithPermissions([SystemPermission::ManageRolesResource->value]));

    $this->get(route('roles.index', ['search' => 'Helper', 'page' => 2]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('roles', 1));

    Role::query()->where('name', 'Helper 8')->firstOrFail()->delete();

    $response = $this->get(route('roles.index', ['search' => 'Helper', 'page' => 2]))->assertRedirect();
    expect($response->headers->get('Location'))->toContain('search=Helper')->toContain('page=1');
});
