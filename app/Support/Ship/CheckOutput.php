<?php

namespace App\Support\Ship;

use Illuminate\Support\Str;

/**
 * Finds, in the output of a failed check command, the part that says what failed. The tools print
 * one JSON result each when an agent runs them (laravel/pao), and text in a person's terminal.
 */
class CheckOutput
{
    /**
     * How many failed tests to show.
     */
    private const int FAILURES = 10;

    /**
     * How many lines of text to show.
     */
    private const int LINES = 40;

    /**
     * How long one message or JSON result may be, in characters.
     */
    private const int LENGTH = 4000;

    /**
     * Lines that only say that something passed, is running, or was called.
     */
    private const string NOISE = '/^(?:pass: .*|Script .* (?:returned with error code \d+|was called via .*)|\s*\d+\/\d+ \[.*|[\s.✓]*)$/u';

    public static function failure(string $output, string $errorOutput): string
    {
        $output = self::plain($output);
        $errorOutput = self::plain($errorOutput);

        $failed = array_filter(self::results($output), fn (array $result): bool => ! in_array($result['result'] ?? 'passed', ['passed', 'pass'], true));

        $text = $failed === []
            ? self::text($output, $errorOutput)
            : implode("\n", array_map(self::describe(...), $failed));

        return str_replace(base_path().'/', '', $text);
    }

    private static function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[\d;?]*[A-Za-z]/', '', str_replace("\r", "\n", $output));
    }

    /**
     * The JSON results in the output. Two can share a line.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function results(string $output): array
    {
        $results = [];

        foreach (preg_split('/(?=\{"tool":")|\n/', $output) ?: [] as $part) {
            $result = str_starts_with($part, '{"tool":"') ? json_decode(Str::beforeLast($part, '}').'}', true) : null;

            if (is_array($result)) {
                $results[] = $result;
            }
        }

        return $results;
    }

    /**
     * @param  array<array-key, mixed>  $result
     */
    private static function describe(array $result): string
    {
        $tests = [
            ...(is_array($result['failures'] ?? null) ? $result['failures'] : []),
            ...(is_array($result['error_details'] ?? null) ? $result['error_details'] : []),
        ];

        if (($result['tool'] ?? null) !== 'pest' || $tests === []) {
            unset($result['instructions'], $result['totals']);

            return Str::limit((string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), self::LENGTH);
        }

        $shown = array_map(fn (mixed $test): string => sprintf(
            "FAILED %s\n  at %s:%s\n  %s",
            str_replace('__pest_evaluable_', '', self::string($test, 'test')),
            self::string($test, 'file'),
            self::string($test, 'line'),
            Str::limit(self::string($test, 'message'), intdiv(self::LENGTH, 4)),
        ), array_slice($tests, 0, self::FAILURES));

        if (count($tests) > self::FAILURES) {
            $shown[] = '... and '.(count($tests) - self::FAILURES).' more failed tests.';
        }

        return implode("\n", $shown);
    }

    private static function string(mixed $test, string $key): string
    {
        $value = data_get($test, $key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The failed tests when there are any, otherwise the end of the step that failed: the commands
     * stop at their first failure.
     */
    private static function text(string $output, string $errorOutput): string
    {
        $lines = array_values(array_filter(
            explode("\n", $output."\n".$errorOutput),
            fn (string $line): bool => ! preg_match('/^\{"tool":"(?!.*"result":"fail)/', $line) && preg_match(self::NOISE, $line) !== 1,
        ));

        $firstFailure = array_find_key($lines, fn (string $line): bool => preg_match('/^\s*FAILED\s/', $line) === 1);

        if ($firstFailure !== null) {
            return implode("\n", array_slice($lines, $firstFailure, self::LINES));
        }

        $lastStep = array_key_last(array_filter($lines, fn (string $line): bool => str_starts_with($line, '> ')));

        return implode("\n", array_slice(array_slice($lines, $lastStep ?? 0), -self::LINES));
    }
}
