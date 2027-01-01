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

it('shows every column of its tables on a desktop, with a long value in every row', function (string $entry) {
    visit(browserPages()[$entry]())->resize(1280, 800)
        ->assertPresent('#app > *')
        ->assertScript('document.querySelectorAll("table").length === document.querySelectorAll("[data-slot=table-container] > table").length', true)
        ->assertScript(<<<'JS'
            (() => {
                const long = 'maria.concepcion.villanueva@procurement.example.com';
                const tables = [...document.querySelectorAll('[data-slot="table-container"]')];

                for (const row of document.querySelectorAll('[data-slot="table-body"] > tr')) {
                    const texts = [];
                    const walker = document.createTreeWalker(row, NodeFilter.SHOW_TEXT);

                    while (walker.nextNode()) {
                        texts.push(walker.currentNode);
                    }

                    const emails = texts.filter((text) => /\S+@\S+/.test(text.data));

                    for (const text of emails.length > 0 ? emails : texts.slice(0, 1)) {
                        text.data = long;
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
