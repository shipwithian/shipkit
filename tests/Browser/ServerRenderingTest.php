<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * A port nothing listens on.
 */
function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    return $port;
}

it('renders every page on the server', function () {
    Process::path(base_path())->timeout(120)->run('npx vp build --ssr')->throw();

    $port = freePort();
    $server = Process::path(base_path())
        ->env(['SSR_TEST_PORT' => (string) $port])
        ->start(['node', '--import', './tests/Browser/fixtures/server-rendering-port.mjs', 'bootstrap/ssr/app.js']);

    try {
        retry(50, fn () => Http::get("http://127.0.0.1:{$port}/health")->throw(), 100, fn (): bool => $server->running());

        $failures = [];

        foreach (browserPages() as $entry => $reach) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();

            preg_match('#<script data-page="app" type="application/json">(.*?)</script>#s', (string) $this->get($reach())->getContent(), $page);
            $rendered = Http::withBody($page[1] ?? '')->post("http://127.0.0.1:{$port}/render");

            if (! $rendered->successful() || strlen(strip_tags((string) $rendered->json('body'))) === 0) {
                $failures[] = "{$entry}: ".($page === [] ? 'the response held no Inertia page' : substr($rendered->body(), 0, 300));
            }
        }

        expect($failures)->toBe([]);
    } finally {
        $server->stop();
    }
});
