<?php

namespace ShipKit\Core\Checks;

/**
 * The tests `.ai/rules/enforcement.md` pairs with a rule, and how a change weakens one. A test
 * is named there by path (`tests/Feature/AgentToolingTest.php`), by folder
 * (`tests/Feature/AccessControl`), or by class name (`ArchitectureTest`). A path in
 * `vendor/shipwithian/shipkit-core/` is read from `packages/shipkit-core/` where the package is
 * developed in the repository, and is otherwise not the project's to change.
 */
class ProtectedTests
{
    private const string CORE_VENDOR_PATH = 'vendor/shipwithian/shipkit-core/';

    private const string CORE_PACKAGE_PATH = 'packages/shipkit-core/';

    /**
     * Calls that leave tests out of a run.
     */
    public const array SKIP_MARKERS = ['->skip(', '->todo(', '->only(', 'markTestSkipped(', 'markTestIncomplete('];

    /**
     * The protected files among the repository's files.
     *
     * @param  list<string>  $files  every file in the repository, relative to its root
     * @return list<string>
     */
    public static function in(string $enforcement, array $files): array
    {
        preg_match_all('/`([^`\s]+)`/', $enforcement, $matches);
        $protected = [];

        foreach (array_unique($matches[1]) as $reference) {
            if (preg_match('/^\w+Test$/', $reference)) {
                $protected = [...$protected, ...array_filter($files, fn (string $file): bool => basename($file) === "{$reference}.php")];

                continue;
            }

            if (! str_starts_with($reference, 'tests/') && ! str_starts_with($reference, self::CORE_VENDOR_PATH.'tests/')) {
                continue;
            }

            $path = str_starts_with($reference, self::CORE_VENDOR_PATH)
                ? self::CORE_PACKAGE_PATH.substr($reference, strlen(self::CORE_VENDOR_PATH))
                : rtrim($reference, '/');

            $protected = [...$protected, ...array_filter($files, fn (string $file): bool => $file === $path || (str_starts_with($file, "{$path}/") && str_ends_with($file, 'Test.php')))];
        }

        $protected = array_values(array_unique($protected));
        sort($protected);

        return $protected;
    }

    /**
     * How a protected file was weakened between two versions, or null when it was not.
     */
    public static function weakening(string $path, string $before, ?string $after): ?string
    {
        if ($after === null) {
            return "{$path} was deleted";
        }

        $before = self::withoutComments($before);
        $after = self::withoutComments($after);
        $testsBefore = self::countTests($before);
        $testsAfter = self::countTests($after);

        if ($testsAfter < $testsBefore) {
            return "{$path} has {$testsAfter} tests, down from {$testsBefore}";
        }

        foreach (self::SKIP_MARKERS as $marker) {
            if (substr_count($after, $marker) > substr_count($before, $marker)) {
                return "{$path} gained {$marker}), which leaves tests out of the run";
            }
        }

        return null;
    }

    /**
     * Pest's it(), test(), and arch() calls, and PHPUnit's test methods.
     */
    private static function countTests(string $source): int
    {
        return (int) preg_match_all('/(?<![\w>:$])(?:it|test|arch)\(|\bfunction\s+test\w*\(/', $source);
    }

    /**
     * The source without comments, so a commented-out test counts as removed.
     */
    private static function withoutComments(string $source): string
    {
        return implode('', array_map(
            fn (mixed $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
            token_get_all($source),
        ));
    }
}
