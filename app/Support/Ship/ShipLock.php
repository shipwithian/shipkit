<?php

namespace App\Support\Ship;

use Closure;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Lets one session ship at a time. The lock file sits in the git directory every worktree of a
 * clone shares, so sessions in separate worktrees take turns instead of racing to push. The
 * operating system drops the lock when its process ends, so a killed ship never blocks the next.
 */
class ShipLock
{
    public const string FILE = 'shipkit-ship.lock';

    /**
     * @var resource|null
     */
    private $handle;

    /**
     * Take the lock, waiting for the session that holds it.
     *
     * @param  Closure(string): void  $onWait  called once, with where the holder works, when there is a wait
     * @return bool whether there was a wait, during which the checkout may have changed
     *
     * @throws RuntimeException when the lock file cannot be opened, or the wait passes the timeout
     */
    public function acquire(string $gitDirectory, string $holder, int $timeout, Closure $onWait): bool
    {
        $path = "{$gitDirectory}/".self::FILE;

        // "e" closes the file in child processes, so a process a check leaves behind cannot keep the lock.
        $handle = @fopen($path, 'c+e');

        if ($handle === false) {
            throw new RuntimeException("The ship lock {$path} could not be opened.");
        }

        $waited = 0;

        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($waited === 0) {
                $onWait(trim((string) stream_get_contents($handle, offset: 0)));
            }

            if ($waited >= $timeout) {
                fclose($handle);

                throw new ShipFailed('Another session is still shipping, so nothing was checked or pushed. Run shipkit:ship again when it is done.', ShipFailed::LOCK_TIMED_OUT);
            }

            Sleep::for(1)->second();
            $waited++;
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $holder);
        fflush($handle);
        $this->handle = $handle;

        return $waited > 0;
    }

    public function release(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
