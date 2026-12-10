<?php

namespace App\Support\Review;

use Illuminate\Support\Facades\Process;

/**
 * Fetches a GitHub issue as JSON and renders it as markdown for the review's `spec.md`. Using
 * `--json` avoids `gh issue view --comments`, which silently writes empty output when stdout is
 * not a TTY.
 */
class IssueSpec
{
    public function fetch(string $issue): string
    {
        $result = Process::run('gh issue view '.escapeshellarg($issue).' --json title,body,comments');

        if ($result->failed()) {
            return $this->unreadable($issue);
        }

        return $this->render($issue, json_decode($result->output(), true));
    }

    public function render(string $issue, mixed $decoded): string
    {
        if (! is_array($decoded) || ! is_string($decoded['title'] ?? null)) {
            return $this->unreadable($issue);
        }

        $sections = [
            "# #{$issue}: {$decoded['title']}",
            trim((string) ($decoded['body'] ?? '')),
        ];

        $comments = $this->renderComments($decoded['comments'] ?? null);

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

            $author = is_array($comment['author'] ?? null) && is_string($comment['author']['login'] ?? null)
                ? $comment['author']['login']
                : 'unknown';
            $body = trim((string) ($comment['body'] ?? ''));

            if ($body !== '') {
                $rendered[] = "**@{$author}:**\n\n{$body}";
            }
        }

        return implode("\n\n---\n\n", $rendered);
    }

    private function unreadable(string $issue): string
    {
        return "Issue #{$issue} could not be read.\n";
    }
}
