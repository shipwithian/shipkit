<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Review\TrunkReviewAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Audits whether a commit on the trunk carries a `shipkit/review` commit status on GitHub, or merged
 * a pull request whose last commit was reviewed in a comment (as a cloud session does), once it
 * is past the grace window, catching direct `git push` bypasses or forgotten `--review=later`
 * runs without falsely flagging an in-flight local review.
 */
#[Signature('shipkit:review-audit
    {commit? : Commit SHA or ref to audit; origin/<trunk> by default}
    {--grace=45 : Minutes to wait before flagging a missing shipkit/review status}')]
#[Description('Fail when a trunk commit past the grace window has no shipkit/review commit status')]
class ReviewAuditCommand extends Command
{
    use ReadsGitHubRepository, ReadsStringOptions, RunsGit;

    public const int DEFAULT_GRACE_MINUTES = 45;

    public function handle(ExecutableFinder $executables, TrunkReviewAudit $audit): int
    {
        try {
            if ($executables->find('gh') === null) {
                throw new RuntimeException('gh is not installed; shipkit:review-audit needs it. Install it from https://cli.github.com.');
            }

            $repository = $this->gitHubRepository() ?? throw new RuntimeException('The origin remote is not on GitHub, so commit statuses cannot be audited.');
            $grace = $this->graceMinutes();
            $ref = $this->stringOption('commit') ?? 'origin/'.(string) config('shipkit.workflow.trunk', 'main');
            $result = $audit->inspect($repository, $ref, $grace);
            $short = $result->shortSha();

            if ($result->withinGrace) {
                $this->components->info("Commit {$short} is {$result->ageMinutes} minutes old (within the {$grace}-minute grace window); skipping review audit.");

                return self::SUCCESS;
            }

            if ($result->reviewed) {
                $this->components->info("Commit {$short} has a ".ReviewCommand::STATUS_CONTEXT.' status, or a review on the pull request it merged.');

                return self::SUCCESS;
            }

            $parent = $this->gitOrNull('rev-parse --verify '.escapeshellarg("{$result->sha}^"));
            $range = $parent === null ? "<base>..{$result->sha}" : trim($parent)."..{$result->sha}";

            $this->components->error("Commit {$short} on {$repository} is {$result->ageMinutes} minutes old and has no ".ReviewCommand::STATUS_CONTEXT." status (pushed without shipkit:ship or review never finished). Run: php artisan shipkit:review {$range} --publish");

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function graceMinutes(): int
    {
        $raw = $this->option('grace');

        if (! is_scalar($raw) || preg_match('/^\d+$/', (string) $raw) !== 1) {
            throw new RuntimeException('--grace must be a non-negative whole number of minutes.');
        }

        return (int) $raw;
    }
}
