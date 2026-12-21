<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * No page of the app takes a file yet, so these tests open a page of their own from
 * tests/Browser/fixtures, which only `composer test:browser` builds.
 */
beforeEach(function () {
    $this->uploads = new ArrayObject;
    $uploads = $this->uploads;

    View::addNamespace('fixtures', __DIR__.'/fixtures');

    Route::middleware('web')->group(function () use ($uploads): void {
        Route::get('/file-dropzone', function (): Response {
            Inertia::setRootView('fixtures::file-dropzone');

            return Inertia::render('fixtures/file-dropzone');
        });

        Route::post('/file-dropzone', function (Request $request) use ($uploads): RedirectResponse {
            $request->validate(['photo' => ['required', 'file']]);
            $uploads['photo'] = $request->file('photo')->getClientOriginalName();
            $uploads['documents'] = array_map(fn ($file): string => $file->getClientOriginalName(), $request->file('documents', []));

            return redirect('/file-dropzone');
        });
    });
});

/**
 * JavaScript that drops or pastes files on a drop zone, as a person's browser would.
 *
 * @param  array<string, array{type: string, bytes: int}>  $files
 */
function giveFiles(string $how, string $input, array $files): string
{
    $files = json_encode($files);

    return <<<JS
        (() => {
            const transfer = new DataTransfer();
            for (const [name, { type, bytes }] of Object.entries({$files})) {
                transfer.items.add(new File([new Uint8Array(bytes)], name, { type }));
            }
            const target = document.querySelector('{$input}');
            const event = '{$how}' === 'paste'
                ? new ClipboardEvent('paste', { clipboardData: transfer, bubbles: true, cancelable: true })
                : new DragEvent('{$how}', { dataTransfer: transfer, bubbles: true, cancelable: true });
            target.dispatchEvent(event);
            return event.defaultPrevented;
        })()
        JS;
}

it('sends a chosen file and dropped files with the form, then empties itself', function () {
    $photo = tempnam(sys_get_temp_dir(), 'photo').'.png';
    file_put_contents($photo, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

    $page = visit('/file-dropzone')
        ->assertButtonDisabled('Upload')
        ->attach('#photo', $photo)
        ->assertSee(basename($photo));

    $page->script(giveFiles('drop', '#documents', ['a.txt' => ['type' => 'text/plain', 'bytes' => 3]]));
    $page->assertSee('a.txt');
    $page->script(giveFiles('drop', '#documents', ['b.txt' => ['type' => 'text/plain', 'bytes' => 4]]));

    $page->assertSee('b.txt')
        ->assertSee('a.txt')
        ->click('role=button[name="Upload"]')
        ->assertDontSee('b.txt')
        ->assertDontSee(basename($photo))
        ->assertButtonDisabled('Upload')
        ->assertNoSmoke();

    expect($this->uploads->getArrayCopy())->toBe(['photo' => basename($photo), 'documents' => ['a.txt', 'b.txt']]);

    unlink($photo);
});

it('takes a pasted file and gives it back when removed', function () {
    $page = visit('/file-dropzone');
    $page->script(giveFiles('paste', '#photo', ['shot.png' => ['type' => 'image/png', 'bytes' => 10]]));

    $page->assertSee('shot.png')
        ->assertButtonEnabled('Upload')
        ->click('role=button[name="Remove shot.png"]')
        ->assertDontSee('shot.png')
        ->assertPresent('#photo:focus')
        ->assertButtonDisabled('Upload');
});

it('refuses a file of the wrong type or size, says why, and keeps the good one', function () {
    $page = visit('/file-dropzone');
    $page->script(giveFiles('drop', '#photo', ['good.png' => ['type' => 'image/png', 'bytes' => 10]]));
    $page->assertSee('good.png');

    $page->script(giveFiles('drop', '#photo', ['notes.txt' => ['type' => 'text/plain', 'bytes' => 10]]));
    $page->assertSee('notes.txt was not added. Choose a PNG file.')
        ->assertSee('good.png')
        ->assertAriaAttribute('#photo', 'describedby', 'photo-hint photo-problems');

    $page->script(giveFiles('drop', '#photo', ['big.png' => ['type' => 'image/png', 'bytes' => 2048]]));
    $page->assertSee('big.png was not added. It is 2 KB, and the limit is 1 KB.')
        ->assertDontSee('notes.txt')
        ->assertSee('good.png');
});

it('says where a file will land, and ignores one that misses', function () {
    $page = visit('/file-dropzone');
    $file = ['a.png' => ['type' => 'image/png', 'bytes' => 10]];

    $page->script(giveFiles('dragover', '#photo', $file));
    $page->assertSee('Drop to add');

    expect($page->script(giveFiles('drop', 'h1', $file)))->toBeTrue();
    $page->assertDontSee('a.png');
});

it('moves focus to the drop zone when the server refuses the form', function () {
    $page = visit('/file-dropzone');
    $page->script(giveFiles('drop', '#documents', ['a.txt' => ['type' => 'text/plain', 'bytes' => 3]]));

    $page->click('role=button[name="Upload"]')
        ->assertSee('The photo field is required.')
        ->assertPresent('#photo[aria-invalid="true"]:focus')
        ->assertSee('a.txt');
});

it('is accessible with files and a refusal showing', function (string $theme) {
    $page = visit('/file-dropzone')->on()->mobile();
    $page = $theme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    $page->script(giveFiles('drop', '#photo', ['notes.txt' => ['type' => 'text/plain', 'bytes' => 10]]));
    $page->script(giveFiles('drop', '#documents', [str_repeat('long-name-', 12).'.txt' => ['type' => 'text/plain', 'bytes' => 3]]));

    $page->assertSee('notes.txt was not added')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
