<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\ConfigBundle\Service\ConfigServiceInterface;

// A configuration answering the values given, an empty string for any other key
final class TestConfig implements ConfigServiceInterface
{
    /** @param array<string, mixed> $values */
    public function __construct(
        private readonly array $values = [],
    ) {
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? '';
    }

    public function getBool($value): bool
    {
        return (bool) $value;
    }

    public function hasParameter(string $parameter): bool
    {
        return isset($this->values[$parameter]);
    }

    public function getContainerParameter(string $parameter): mixed
    {
        return null;
    }

    public function invalidateCache(): void
    {
    }

    public function loadAll(): array
    {
        return $this->values;
    }

    public function loadDefaultConfig(string $jsonPath): void
    {
    }
}
