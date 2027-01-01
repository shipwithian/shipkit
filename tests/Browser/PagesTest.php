<?php

use App\Models\User;

it('opens without script errors, accessibility problems, or sideways scrolling', function (string $entry, string $theme) {
    $url = browserPages()[$entry]();
    $component = explode(':', $entry)[0];
    $page = visit($url)->on()->mobile();
    $page = $theme === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->assertScript('JSON.parse(document.querySelector("script[data-page]").textContent).component', $component)
        ->assertPresent('#app > *')
        ->assertNoSmoke()
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues();
})->with(array_keys(browserPages()))->with(['light', 'dark']);

it('lets keyboard users jump past the navigation', function () {
    $this->actingAs(User::factory()->create());

    visit(route('dashboard'))
        ->keys('css=body', 'Tab')
        ->assertPresent('a[href="#main-content"]:focus')
        ->keys('a[href="#main-content"]', 'Enter')
        ->assertPresent('#main-content:focus');
});
