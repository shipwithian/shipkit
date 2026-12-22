<?php

namespace App\Support\Review;

use Illuminate\Support\Facades\Process;

/**
 * Fetches a GitHub issue and its comments and renders them as markdown for the review's `spec.md`.
 * It uses gh's REST calls, because cloud sessions refuse the GraphQL ones behind `gh issue`.
 */
class IssueSpec
{
    /**
     * Fetch and render the spec issue, reporting whether it could be read so the caller can warn
     * instead of silently falling back to commit messages.
     */
    public function fetch(string $issue): IssueSpecResult
    {
        $path = "repos/{owner}/{repo}/issues/{$issue}";
        $result = Process::run('gh api '.escapeshellarg($path));
        $comments = $result->failed() ? $result : Process::run('gh api '.escapeshellarg("{$path}/comments?per_page=100"));

        if ($comments->failed()) {
            return new IssueSpecResult(
                contents: $this->unreadable($issue),
                readable: false,
                reason: $this->firstLine($comments->errorOutput()),
            );
        }

        $rendered = $this->render($issue, json_decode($result->output(), true), json_decode($comments->output(), true));

        if ($rendered === null) {
            return new IssueSpecResult(
                contents: $this->unreadable($issue),
                readable: false,
                reason: 'gh returned unexpected JSON',
            );
        }

        return new IssueSpecResult(
            contents: $rendered,
            readable: true,
        );
    }

    private function render(string $issue, mixed $decoded, mixed $comments): ?string
    {
        if (! is_array($decoded) || ! is_string($decoded['title'] ?? null)) {
            return null;
        }

        $sections = [
            "# #{$issue}: {$decoded['title']}",
            trim((string) ($decoded['body'] ?? '')),
        ];

        $comments = $this->renderComments($comments);

        if ($comments !== '') {
            $sections[] = "## Comments\n\n{$comments}";
        }

        return implode("\n\n", array_filter($sections, fn (string $section): bool => $section !== ''))."\n";
    }

    private function renderComments(mixed $comments): string
    {
        if (! is_array($comments)) {
            return '';
        }

        $rendered = [];

        foreach ($comments as $comment) {
            if (! is_array($comment)) {
                continue;
            }

            $author = is_array($comment['user'] ?? null) && is_string($comment['user']['login'] ?? null)
                ? $comment['user']['login']
                : 'unknown';
            $body = trim((string) ($comment['body'] ?? ''));

            if ($body !== '') {
                $rendered[] = "**@{$author}:**\n\n{$body}";
            }
        }

        return implode("\n\n---\n\n", $rendered);
    }

    private function firstLine(string $text): ?string
    {
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $trimmed = trim($line);

            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return null;
    }

    private function unreadable(string $issue): string
    {
        return "Issue #{$issue} could not be read.\n";
    }
}
