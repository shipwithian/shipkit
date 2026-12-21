<?php

namespace App\Console\Commands;

use App\Support\Agents\AgentDefinitions;
use App\Support\Eloquent\GuardedModelMap;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SimpleXMLElement;

#[Signature('shipkit:verify')]
#[Description("Fail unless ShipKit's checks run in this project and its guarded models are mapped")]
class VerifyCommand extends Command
{
    /**
     * The directory, relative to the project, that holds ShipKit's checks.
     */
    public const string TESTS_DIRECTORY = 'tests/ShipKit';

    public function handle(GuardedModelMap $models, AgentDefinitions $agents): int
    {
        $problems = [
            ...$this->testsuiteProblems(),
            ...$this->configProblems($models),
            ...$this->agentProblems($agents),
        ];

        if ($problems !== []) {
            $this->components->error('ShipKit is not fully enforced in this project.');
            $this->components->bulletList($problems);

            return self::FAILURE;
        }

        $this->components->info("ShipKit's checks are registered and its guarded models are mapped.");

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function testsuiteProblems(): array
    {
        $missing = 'Register ShipKit\'s checks in phpunit.xml: <testsuite name="ShipKit"><directory>'.self::TESTS_DIRECTORY.'</directory></testsuite>. Without it, none of them run.';
        $path = collect([base_path('phpunit.xml'), base_path('phpunit.xml.dist')])->first(fn (string $path): bool => is_file($path));

        if ($path === null) {
            return [$missing];
        }

        $xml = simplexml_load_string((string) file_get_contents($path));

        if (! $xml instanceof SimpleXMLElement) {
            return [$missing];
        }

        foreach ($xml->xpath('//testsuites/testsuite/directory') ?: [] as $directory) {
            if (Str::of((string) $directory)->trim()->chopStart('./')->rtrim('/')->toString() === self::TESTS_DIRECTORY) {
                return $this->defaultTestsuiteProblems($xml, (string) $directory->xpath('..')[0]['name']);
            }
        }

        return [$missing];
    }

    /**
     * PHPUnit runs every testsuite unless `defaultTestSuite` lists some, and then only those.
     *
     * @return list<string>
     */
    private function defaultTestsuiteProblems(SimpleXMLElement $xml, string $suite): array
    {
        $default = (string) $xml['defaultTestSuite'];

        if ($default === '' || in_array($suite, array_map(trim(...), explode(',', $default)), true)) {
            return [];
        }

        return ["Add {$suite} to defaultTestSuite in phpunit.xml. Without it, a plain test run skips ShipKit's checks."];
    }

    /**
     * @return list<string>
     */
    private function configProblems(GuardedModelMap $models): array
    {
        if (! is_file(config_path('shipkit.php'))) {
            return ['Publish config/shipkit.php and map the application\'s guarded models: php artisan vendor:publish --tag=shipkit-config'];
        }

        return $models->misconfigurations();
    }

    /**
     * Installed agent definitions that are missing or out of date. Checked only where
     * `.claude/agents` exists: it is gitignored, so CI never has it, and `shipkit:doctor` reports
     * a project that never installed them.
     *
     * @return list<string>
     */
    private function agentProblems(AgentDefinitions $agents): array
    {
        if (! $agents->claudeCodeIsSetUp() || ! is_dir(base_path(AgentDefinitions::TARGET_DIRECTORY))) {
            return [];
        }

        try {
            $outdated = $agents->outdated();
        } catch (InvalidArgumentException $exception) {
            return [$exception->getMessage()];
        }

        return $outdated === []
            ? []
            : ['These agent definitions are missing or out of date in '.AgentDefinitions::TARGET_DIRECTORY.': '.implode(', ', $outdated).'. Run `php artisan shipkit:agents`.'];
    }
}
