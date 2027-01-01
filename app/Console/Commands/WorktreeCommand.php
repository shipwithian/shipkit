<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\IsolatesChildProcesses;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gives a session its own worktree, so every feature is built apart from the others and from the
 * main checkout: a branch cut from the latest trunk, with its own dependencies, .env, database,
 * dev server port, and session cookie. Creating one also removes the worktrees this command made
 * whose work is all on the trunk, and lists those it had to keep.
 */
#[Signature('shipkit:worktree
    {name : Names the worktree and its branch after the change, such as orders-export}
    {--remove : Remove the worktree and its branch, once all of its work is on the trunk}')]
#[Description('Create a worktree ready to build and ship from, or finish setting up one that exists')]
class WorktreeCommand extends Command
{
    use IsolatesChildProcesses, ReadsStringOptions, RunsGit;

    /**
     * Where worktrees live, inside the main checkout and gitignored, as Claude Code's own do.
     */
    public const string DIRECTORY = '.claude/worktrees';

    /**
     * Marks, in a worktree's private git directory, one this command created. Only these are
     * removed on their own: another tool may still have a session in one it made.
     */
    public const string MARKER = 'shipkit-worktree';

    /**
     * How long a worktree with nothing left to ship stays before it is removed, in hours.
     */
    public const int KEEP_HOURS = 24;

    /**
     * The first of the 1000 ports a worktree's dev server may get, above the ones the verify-app
     * skill takes, so a worktree can be served and verified at once.
     */
    public const int FIRST_PORT = 9200;

    public const int SETUP_TIMEOUT = 1800;

    public function handle(): int
    {
        $name = $this->stringOption('name') ?? '';

        try {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $name) !== 1) {
                throw new RuntimeException("Name the worktree after the change with letters, digits, dots, and dashes, such as orders-export; got \"{$name}\".");
            }

            $root = dirname(trim($this->git('rev-parse --path-format=absolute --git-common-dir', 'finding the main checkout')));
            $path = "{$root}/".self::DIRECTORY."/{$name}";
            $trunk = (string) config('shipkit.workflow.trunk', 'main');
            $this->git('fetch --quiet origin '.escapeshellarg($trunk), "fetching origin/{$trunk}");

            if ($this->option('remove')) {
                $this->remove($path, $trunk);
                $this->components->info("Removed the worktree {$name} and its branch.");

                return self::SUCCESS;
            }

            $this->removeFinished($root, $path, $trunk);

            if (! File::exists("{$path}/.git")) {
                $this->git('worktree add --quiet --no-track -b '.escapeshellarg($name).' '.escapeshellarg($path).' '.escapeshellarg("origin/{$trunk}"), "creating the worktree {$name}");
                File::put($this->gitDirectory($path).'/'.self::MARKER, '');
            }

            $this->writeEnvironment($root, $path);
            $this->setUp($name, $path);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // Printed plainly: the info component would shorten the path, and a session needs all of it.
        $this->line("Ready: {$path}");
        $this->components->bulletList([
            'Work only in that folder: move the session into it, or use its absolute paths.',
            'Commit there and ship with `php artisan shipkit:ship`, which waits its turn, rebases, checks, and pushes.',
        ]);

        return self::SUCCESS;
    }

    /**
     * Start from .env.example, so the worktree gets its own key and database, and carry over the
     * project's SHIPKIT_ settings, which decide how it ships. Its dev server port and session cookie
     * come from its path, as the verify-app skill picks its port: browsers share cookies across the
     * ports of localhost. An existing .env is kept.
     */
    private function writeEnvironment(string $root, string $path): void
    {
        if (File::exists("{$path}/.env") || ! File::exists("{$path}/.env.example")) {
            return;
        }

        $example = File::get("{$path}/.env.example");
        $settings = File::exists("{$root}/.env") ? preg_grep('/^SHIPKIT_\w+=/', File::lines("{$root}/.env")->all()) : [];

        foreach ($settings ?: [] as $setting) {
            $key = strstr($setting, '=', true);
            $example = rtrim((string) preg_replace("/^{$key}=.*\\R?/m", '', $example))."\n{$setting}\n";
        }

        // The POSIX checksum `.ai/skills/verify-app/scripts/drive.sh` takes of the same path.
        $id = (int) Process::input($path)->run('cksum')->throw()->output();
        $port = self::FIRST_PORT + $id % 1000;

        $example = $this->withSetting($example, 'APP_URL', "http://localhost:{$port}");
        $example = $this->withSetting($example, 'SERVER_PORT', (string) $port);
        $example = $this->withSetting($example, 'SESSION_COOKIE', Str::slug(basename($path))."-{$id}-session");

        File::put("{$path}/.env", $example);
        $this->components->info("Its dev server (`composer dev`) is at http://localhost:{$port}.");

        if (preg_match('/^DB_CONNECTION=(?!sqlite\s*$)(\S+)/m', $example, $match) === 1) {
            $this->components->warn("The worktree's .env uses {$match[1]}, so it may share a database with other worktrees. Give it its own DB_DATABASE before running migrations that others do not have.");
        }

        if (preg_match_all('/^(CACHE_STORE|SESSION_DRIVER|QUEUE_CONNECTION|BROADCAST_CONNECTION)=["\']?(?:redis|memcached|dynamodb)\b/m', $example, $matches) > 0) {
            $this->components->warn("The worktree's .env points ".implode(', ', $matches[1]).' at a server other worktrees share, so one may read the other\'s cache or run its queued jobs. Give it its own REDIS_PREFIX and CACHE_PREFIX.');
        }
    }

    /**
     * The .env with the key set, in place of its line when it has one.
     */
    private function withSetting(string $environment, string $key, string $value): string
    {
        $replaced = (string) preg_replace("/^{$key}=[^\r\n]*/m", "{$key}={$value}", $environment, count: $count);

        return $count > 0 ? $replaced : rtrim($environment)."\n{$key}={$value}\n";
    }

    private function setUp(string $name, string $path): void
    {
        $this->components->info('Setting it up (composer setup). This takes under a minute with warm package caches.');

        $result = Process::path($path)->timeout(self::SETUP_TIMEOUT)->env($this->withoutLoadedEnvironment())->run('composer setup');

        if ($result->failed()) {
            $lines = explode("\n", trim($result->output()."\n".$result->errorOutput()));
            $this->line(implode("\n", array_slice($lines, -30)));

            throw new RuntimeException("The worktree exists, but its setup failed. Fix the cause and run `php artisan shipkit:worktree {$name}` again to finish it.");
        }
    }

    /**
     * Remove the worktrees this command created that have nothing left to ship and have not moved
     * for a day. Advice more than duty: one that cannot be removed is left for later, and one that
     * still holds work is listed, so it is not forgotten.
     */
    private function removeFinished(string $root, string $keep, string $trunk): void
    {
        $kept = [];

        foreach (File::glob("{$root}/".self::DIRECTORY.'/*/.git') as $file) {
            $path = dirname($file);

            try {
                $directory = $this->gitDirectory($path);
                $lastMoved = File::exists("{$directory}/logs/HEAD") ? File::lastModified("{$directory}/logs/HEAD") : now()->getTimestamp();

                if ($path === $keep || ! File::exists("{$directory}/".self::MARKER) || $lastMoved > now()->subHours(self::KEEP_HOURS)->getTimestamp()) {
                    continue;
                }

                if (($work = $this->unshippedWork($path, $trunk)) !== null) {
                    $kept[] = $work;

                    continue;
                }

                $this->remove($path, $trunk);
                $this->components->info('Removed the finished worktree '.basename($path).'.');
            } catch (RuntimeException) {
                continue;
            }
        }

        if ($kept !== []) {
            $this->components->warn('Worktrees left idle for over a day that still hold work. Ship it, or ask the user before discarding it:');
            $this->components->bulletList($kept);
        }
    }

    /**
     * @throws RuntimeException when the worktree holds work that is not on the trunk, or is in use
     */
    private function remove(string $path, string $trunk): void
    {
        $name = basename($path);

        if (! File::exists("{$path}/.git")) {
            throw new RuntimeException("There is no worktree {$name} in ".self::DIRECTORY.'.');
        }

        if (str_starts_with(getcwd().'/', "{$path}/")) {
            throw new RuntimeException("This session is inside {$name}. Remove it from the main checkout.");
        }

        if (($work = $this->unshippedWork($path, $trunk)) !== null) {
            throw new RuntimeException($work);
        }

        $in = '-C '.escapeshellarg($path);
        $branch = trim($this->git("{$in} rev-parse --abbrev-ref HEAD", "reading the branch of {$name}"));
        $this->git('worktree remove '.escapeshellarg($path), "removing {$name}");

        if ($branch !== 'HEAD' && $branch !== $trunk) {
            $this->git('branch -D '.escapeshellarg($branch), "deleting the branch {$branch}");
        }
    }

    /**
     * What the worktree holds that is not on the trunk, in a sentence, or null when it holds nothing.
     */
    private function unshippedWork(string $path, string $trunk): ?string
    {
        $name = basename($path);
        $in = '-C '.escapeshellarg($path);

        if (trim($this->git("{$in} status --porcelain", "reading {$name}")) !== '') {
            return "{$name} has uncommitted changes, so it was kept.";
        }

        if ((int) trim($this->git("{$in} rev-list --count ".escapeshellarg("origin/{$trunk}..HEAD"), "comparing {$name} with {$trunk}")) > 0) {
            return "{$name} has commits that are not on {$trunk}, so it was kept. Ship them first.";
        }

        return null;
    }

    private function gitDirectory(string $path): string
    {
        return trim($this->git('-C '.escapeshellarg($path).' rev-parse --absolute-git-dir', 'finding the git directory of '.basename($path)));
    }
}
