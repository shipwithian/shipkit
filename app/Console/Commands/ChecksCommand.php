<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Checks\ProtectedTests;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Refuses a range of commits that weakens a test `.ai/rules/enforcement.md` pairs with a rule:
 * deletes it, removes tests from it, or skips them. Which tests are protected is read from the
 * start of the range, so removing a row and its test together is caught too. A commit with a
 * `Weakens-check: <TestName> <reason>` trailer lets that test's weakening through, and the reason
 * is printed, so a deliberate change is still possible and always explained, test by test. `shipkit:ship` runs it before the
 * push, and CI runs it on every push to the trunk.
 */
#[Signature('shipkit:checks {range : The commits to check, as <from>..<to>}')]
#[Description('Refuse commits that weaken a check listed in .ai/rules/enforcement.md, unless they say why')]
class ChecksCommand extends Command
{
    use ReadsStringOptions, RunsGit;

    public const string ENFORCEMENT = '.ai/rules/enforcement.md';

    public const string TRAILER = 'Weakens-check';

    public function handle(): int
    {
        try {
            [$base, $end] = $this->range();
            $enforcement = Process::run('git show '.escapeshellarg("{$base}:".self::ENFORCEMENT));

            if ($enforcement->failed()) {
                $this->components->info('No '.self::ENFORCEMENT.' at the start of the range, so no test is protected.');

                return self::SUCCESS;
            }

            $files = preg_split('/\R/', trim($this->git('ls-tree -r --name-only '.escapeshellarg($base), 'listing the files')), flags: PREG_SPLIT_NO_EMPTY) ?: [];
            $weakened = [];

            foreach (ProtectedTests::in($enforcement->output(), $files) as $path) {
                $before = $this->git('show '.escapeshellarg("{$base}:{$path}"), "reading {$path}");
                $after = Process::run('git show '.escapeshellarg("{$end}:{$path}"));

                if ($after->failed() && isset(($renames ??= $this->renames($base, $end))[$path])) {
                    $after = Process::run('git show '.escapeshellarg("{$end}:{$renames[$path]}"));
                }
                $weakening = ProtectedTests::weakening($path, $before, $after->successful() ? $after->output() : null);

                if ($weakening !== null) {
                    $weakened[$path] = $weakening;
                }
            }

            if ($weakened === []) {
                $this->components->info('No protected test was weakened.');

                return self::SUCCESS;
            }

            preg_match_all('/^'.self::TRAILER.':\s*(.+)$/m', $this->git('log --format=%B '.escapeshellarg("{$base}..{$end}"), 'reading the commit messages'), $trailers);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $explained = [];
        $unexplained = [];

        foreach ($weakened as $path => $weakening) {
            $test = basename($path, '.php');
            $reasons = array_values(array_filter(array_map(trim(...), $trailers[1]), fn (string $reason): bool => (bool) preg_match('/\b'.preg_quote($test, '/').'\b/', $reason)));

            if ($reasons === []) {
                $unexplained[] = $weakening;
            } else {
                $explained[] = "{$weakening}. Reason: ".implode('; ', $reasons);
            }
        }

        if ($explained !== []) {
            $this->components->warn('These commits weaken protected tests, and say why:');
            $this->components->bulletList($explained);
        }

        if ($unexplained === []) {
            return self::SUCCESS;
        }

        $this->components->error('These commits weaken tests that '.self::ENFORCEMENT.' pairs with a rule, without saying why:');
        $this->components->bulletList($unexplained);
        $this->components->info('Restore them. If the change is deliberate, add a trailer line naming each test to the commit message: '.self::TRAILER.': <TestName> <reason>.');

        return self::FAILURE;
    }

    /**
     * The files Git sees as moved between the two ends, old path to new, so a moved test is
     * compared with its new copy instead of counting as deleted.
     *
     * @return array<string, string>
     */
    private function renames(string $base, string $end): array
    {
        $renames = [];
        $status = $this->git('diff --find-renames --name-status '.escapeshellarg($base).' '.escapeshellarg($end), 'finding moved files');

        foreach (preg_split('/\R/', trim($status), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $columns = explode("\t", $line);

            if (count($columns) === 3 && str_starts_with($columns[0], 'R')) {
                $renames[$columns[1]] = $columns[2];
            }
        }

        return $renames;
    }

    /**
     * @return array{string, string}
     *
     * @throws RuntimeException when the range is not <from>..<to>
     */
    private function range(): array
    {
        $range = $this->stringOption('range') ?? '';

        if (str_contains($range, '...') || ! preg_match('/^(\S+?)\.\.(\S+)$/', $range, $ends) || str_contains($ends[2], '..')) {
            throw new RuntimeException("The range is <from>..<to>; got \"{$range}\".");
        }

        return [$ends[1], $ends[2]];
    }
}
