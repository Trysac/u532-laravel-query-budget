<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\PackageManifest;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase as PhpUnitTestCase;
use Trysac\LaravelQueryBudget\QueryBudgetServiceProvider;

/**
 * Proves that Laravel's own package discovery finds the service provider from the real composer.json.
 *
 * Laravel reads `extra.laravel` of every installed package from vendor/composer/installed.json and
 * writes the provider list to the packages manifest. This test takes the `extra` section of the real
 * composer.json, writes it into a generated installed.json and runs Illuminate's PackageManifest on it.
 * No getPackageProviders() registration is involved. Composer copies `extra` into installed.json when
 * the package is installed; the copy here is the only part simulated.
 *
 * @internal
 */
final class PackageDiscoveryTest extends PhpUnitTestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/query-budget-discovery-' . bin2hex(random_bytes(6));
        mkdir($this->workDir . '/vendor/composer', 0o777, true);
        mkdir($this->workDir . '/bootstrap/cache', 0o777, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->workDir);
    }

    #[TestDox('composer.json declares the provider in extra.laravel.providers')]
    public function testComposerJsonDeclaresProvider(): void
    {
        $providers = $this->declaredProviders($this->realComposerJson());

        self::assertContains(QueryBudgetServiceProvider::class, $providers, 'composer.json has no extra.laravel.providers entry for the provider');
    }

    #[TestDox('Laravel package discovery finds the provider from the real composer.json')]
    public function testProviderIsDiscoveredFromComposerExtra(): void
    {
        $this->writeInstalledPackage($this->realComposerJson());

        $manifest = new PackageManifest(new Filesystem(), $this->workDir, $this->workDir . '/bootstrap/cache/packages.php');

        self::assertContains(QueryBudgetServiceProvider::class, $manifest->providers());
    }

    /**
     * @return array<string, mixed>
     */
    private function realComposerJson(): array
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new \RuntimeException('composer.json does not decode to an object');
        }

        $composer = [];
        foreach ($decoded as $key => $value) {
            $composer[(string) $key] = $value;
        }

        return $composer;
    }

    /**
     * @param array<string, mixed> $composer
     *
     * @return list<mixed>
     */
    private function declaredProviders(array $composer): array
    {
        $extra = $composer['extra'] ?? null;
        $laravel = is_array($extra) ? ($extra['laravel'] ?? null) : null;
        $providers = is_array($laravel) ? ($laravel['providers'] ?? null) : null;

        return is_array($providers) ? array_values($providers) : [];
    }

    /**
     * @param array<string, mixed> $composer
     */
    private function writeInstalledPackage(array $composer): void
    {
        $name = $composer['name'] ?? null;
        $installed = ['packages' => [[
            'name' => is_string($name) ? $name : '',
            'type' => 'library',
            'extra' => $composer['extra'] ?? [],
        ]]];

        file_put_contents(
            $this->workDir . '/vendor/composer/installed.json',
            json_encode($installed, JSON_THROW_ON_ERROR),
        );
    }
}
