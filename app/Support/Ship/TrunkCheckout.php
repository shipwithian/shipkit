<?php

namespace App\Support\Ship;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;

/**
 * The worktree that has the trunk checked out, usually the main checkout. Every new session starts
 * there, with its CLAUDE.md, skills, and commands, and nobody works in it, so unless each ship moves
 * it forward, sessions start from an ever older copy of the project.
 */
class TrunkCheckout
{
    /**
     * What `boost:update` and `shipkit:agents` write into the agent folders git ignores.
     */
    private const string GUIDANCE = '#^(?:\.ai/|boost\.json$|config/(?:boost|shipkit)\.php$)#';

    private const string NEEDS_SETUP = '#^(?:composer\.lock$|package-lock\.json$|database/migrations/)#';

    /**
     * @param  array<string, string|false>  $environment  for commands run there, without this worktree's .env
     */
    public function __construct(private readonly string $trunk, private readonly array $environment) {}

    /**
     * Fast-forward it to the commit and refresh its agent files. Null when it was left alone: it is
     * not checked out anywhere, has changes, or cannot fast-forward.
     *
     * @return array{path: string, notes: list<string>}|null
     */
    public function moveTo(string $commit): ?array
    {
        $path = $this->path();

        if ($path === null || ! $this->isClean($path)) {
            return null;
        }

        $before = trim($this->in($path, 'git rev-parse HEAD')->output());

        if ($this->in($path, 'git merge --ff-only --quiet '.escapeshellarg($commit))->failed()) {
            return null;
        }

        $changed = explode("\n", trim($this->in($path, 'git diff --name-only '.escapeshellarg($before).' '.escapeshellarg($commit))->output()));
        $notes = [];

        if (preg_grep(self::NEEDS_SETUP, $changed)) {
            $notes[] = 'Its dependencies or migrations changed. Before running the app there: composer install, npm install, php artisan migrate.';
        }

        if (preg_grep(self::GUIDANCE, $changed) && $this->in($path, 'php artisan boost:update --no-interaction && php artisan shipkit:agents --no-interaction')->failed()) {
            $notes[] = 'Its agent files could not be refreshed. Run there: php artisan boost:update && php artisan shipkit:agents.';
        }

        return ['path' => $path, 'notes' => $notes];
    }

    private function path(): ?string
    {
        foreach (explode("\n\n", Process::run('git worktree list --porcelain')->output()) as $worktree) {
            if (preg_match('/^worktree (.+)$/m', $worktree, $match) === 1 && preg_match('/^branch refs\/heads\/'.preg_quote($this->trunk, '/').'$/m', $worktree) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    private function isClean(string $path): bool
    {
        $status = $this->in($path, 'git status --porcelain --untracked-files=no');

        return $status->successful() && trim($status->output()) === '';
    }

    private function in(string $path, string $command): ProcessResult
    {
        return Process::path($path)->env($this->environment)->timeout(120)->run($command);
    }
}
