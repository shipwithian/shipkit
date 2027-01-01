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

it('shows every column of its tables on a desktop, with long email addresses', function (string $entry) {
    visit(browserPages()[$entry]())->resize(1280, 800)
        ->assertPresent('#app > *')
        ->assertScript(<<<'JS'
            (() => {
                const tables = [...document.querySelectorAll('[data-slot="table-container"]')];

                for (const table of tables) {
                    const walker = document.createTreeWalker(table, NodeFilter.SHOW_TEXT);

                    while (walker.nextNode()) {
                        walker.currentNode.data = walker.currentNode.data.replace(
                            /\S+@\S+/,
                            'maria.concepcion.villanueva@procurement.example.com',
                        );
                    }
                }

                return tables.filter((table) => table.scrollWidth > table.clientWidth)
                    .map((table) => table.scrollWidth + ' > ' + table.clientWidth + ': ' + table.querySelector('thead').innerText)
                    .join('; ');
            })()
            JS, '');
})->with(array_keys(browserPages()));

it('lets keyboard users jump past the navigation', function () {
    $this->actingAs(User::factory()->create());

    visit(route('dashboard'))
        ->keys('css=body', 'Tab')
        ->assertPresent('a[href="#main-content"]:focus')
        ->keys('a[href="#main-content"]', 'Enter')
        ->assertPresent('#main-content:focus');
});
