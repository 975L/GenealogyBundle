<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests;

use PHPUnit\Framework\TestCase;

// Offline guard that config/vendor-assets.json and the vendored files it declares agree
class VendorAssetsTest extends TestCase
{
    // Every file declared in the manifest is shipped
    public function testEveryDeclaredFileIsShipped(): void
    {
        foreach ($this->manifest() as $library) {
            foreach (array_keys($library['files']) as $path) {
                $this->assertFileExists($this->root() . '/' . $path, sprintf('"%s" declares "%s", which this bundle does not ship.', $library['name'], $path));
            }
        }
    }

    // The version in the manifest against the one the library prints in its own header
    public function testEveryLibraryShipsTheVersionItDeclares(): void
    {
        foreach ($this->manifest() as $library) {
            if (null === $library['marker']) {
                continue;
            }

            $marker = str_replace('%version%', $library['version'], (string) $library['marker']);
            $found = array_any(array_keys($library['files']), fn (string $path): bool => str_contains((string) file_get_contents($this->root() . '/' . $path), $marker));

            $this->assertTrue($found, sprintf('No file of "%s" carries "%s": the shipped copy is not the version the manifest declares.', $library['name'], $marker));
        }
    }

    // A library printing no version, as three.js, is pinned by the digest of the file its url returned
    public function testALibraryWithoutAVersionBannerIsPinnedByItsDigest(): void
    {
        foreach ($this->manifest() as $library) {
            if (null !== $library['marker']) {
                $this->assertNull($library['sha256'], sprintf('"%s" carries both a marker and a digest, so nothing says which one is authoritative.', $library['name']));

                continue;
            }

            $this->assertNotNull($library['sha256'], sprintf('"%s" prints no version and pins no digest, so nothing at all says which release is on disk.', $library['name']));
            $this->assertSame($library['sha256'], hash_file('sha256', $this->root() . '/' . array_key_first($library['files'])), sprintf('The shipped "%s" is not the file its source url returned.', $library['name']));
        }
    }

    // A test fixture never lands in public/, and a runtime library always does
    public function testATestFixtureIsNeverServedToSites(): void
    {
        foreach ($this->manifest() as $library) {
            $this->assertContains($library['scope'], ['runtime', 'tests'], sprintf('"%s" declares an unknown scope.', $library['name']));

            foreach (array_keys($library['files']) as $path) {
                'tests' === $library['scope']
                    ? $this->assertStringStartsNotWith('public/', $path, sprintf('"%s" only ever serves the tests, and "%s" is under public/, which every site is served from.', $library['name'], $path))
                    : $this->assertStringStartsWith('public/', $path, sprintf('"%s" is served to sites but ships "%s" outside public/.', $library['name'], $path));
            }
        }
    }

    // Every name tree-3d.js calls on 3d-force-graph and three.js is still in the shipped files, catching an upstream rename on a version bump
    public function testEveryLibraryStillCarriesTheApiThisBundleCalls(): void
    {
        foreach ($this->manifest() as $library) {
            $shipped = '';

            foreach (array_keys($library['files']) as $path) {
                if (str_ends_with($path, '.js')) {
                    $shipped .= file_get_contents($this->root() . '/' . $path);
                }
            }

            foreach ($library['api'] as $symbol) {
                $this->assertStringContainsString($symbol, $shipped, sprintf('"%s" no longer carries "%s", which this bundle calls on it - the shipped version is not one the code can drive.', $library['name'], $symbol));
            }
        }
    }

    // Every file carries the https url, pinned to the version, that bin/vendor-assets.sh fetches it from
    public function testEveryFileCarriesTheSourceItIsFetchedFrom(): void
    {
        foreach ($this->manifest() as $library) {
            foreach ($library['files'] as $path => $url) {
                $this->assertStringStartsWith('https://', $url, sprintf('"%s" is fetched over something other than https.', $path));
                $this->assertStringContainsString('%version%', $url, sprintf('The source of "%s" pins no version, so it would silently fetch a different one.', $path));
            }
        }
    }

    // Every entry carries what the script and the readme read off it
    public function testEveryEntryCarriesTheExpectedKeys(): void
    {
        foreach ($this->manifest() as $library) {
            foreach (['name', 'version', 'scope', 'license', 'home', 'marker', 'sha256', 'api', 'files'] as $key) {
                $this->assertArrayHasKey($key, $library, sprintf('A vendored library misses the "%s" key', $key));
            }

            $this->assertNotSame([], $library['files']);
            $this->assertNotSame([], $library['api'], sprintf('"%s" declares no api at all, so the guard above would pass whatever it ships.', $library['name']));
        }
    }

    // The manifest decoded, never empty
    /** @return array<int, array<string, mixed>> */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents($this->root() . '/config/vendor-assets.json'), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertNotSame([], $manifest);

        return $manifest;
    }

    // The root of the bundle
    private function root(): string
    {
        return \dirname(__DIR__);
    }
}
