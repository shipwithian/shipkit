<?php

namespace ShipKit\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use ShipKit\Core\Checks\ProtectedTests;
use ShipKit\Core\Console\Concerns\RunsGit;

/**
 * Refuses a range of commits that weakens a test `.ai/rules/enforcement.md` pairs with a rule:
 * deletes it, removes tests from it, or skips them. Which tests are protected is read from the
 * start of the range, so removing a row and its test together is caught too. A commit with a
 * `Weakens-check: <reason>` trailer lets the range through, and the reason is printed, so a
 * deliberate change is still possible and always explained. `shipkit:ship` runs it before the
 * push, and CI runs it on every push to the trunk.
 */
#[Signature('shipkit:checks {range : The commits to check, as <from>..<to>}')]
#[Description('Refuse commits that weaken a check listed in .ai/rules/enforcement.md, unless they say why')]
class ChecksCommand extends Command
{
    use RunsGit;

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
                $weakening = ProtectedTests::weakening($path, $before, $after->successful() ? $after->output() : null);

                if ($weakening !== null) {
                    $weakened[] = $weakening;
                }
            }

            if ($weakened === []) {
                $this->components->info('No protected test was weakened.');

                return self::SUCCESS;
            }

            preg_match_all('/^'.self::TRAILER.':\s*(.+)$/m', $this->git('log --format=%B '.escapeshellarg("{$base}..{$end}"), 'reading the commit messages'), $reasons);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($reasons[1] !== []) {
            $this->components->warn('These commits weaken protected tests, and say why:');
            $this->components->bulletList([...$weakened, ...array_map(fn (string $reason): string => 'Reason: '.trim($reason), $reasons[1])]);

            return self::SUCCESS;
        }

        $this->components->error('These commits weaken tests that '.self::ENFORCEMENT.' pairs with a rule:');
        $this->components->bulletList($weakened);
        $this->components->info('Restore them. If the change is deliberate, say why in the commit message with a trailer line: '.self::TRAILER.': <reason>.');

        return self::FAILURE;
    }

    /**
     * @return array{string, string}
     *
     * @throws RuntimeException when the range is not <from>..<to>
     */
    private function range(): array
    {
        $range = (string) $this->argument('range');

        if (! preg_match('/^([^.\s]+)\.\.([^.\s]+)$/', $range, $ends)) {
            throw new RuntimeException("The range is <from>..<to>; got \"{$range}\".");
        }

        return [$ends[1], $ends[2]];
    }
}
