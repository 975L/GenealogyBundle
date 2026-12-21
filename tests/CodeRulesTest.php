<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests;

use c975L\ConfigBundle\Test\CodeRulesTestCase;

// The audit's rules replayed on the bundle's code (see ConfigBundle's CodeRulesTestCase)
class CodeRulesTest extends CodeRulesTestCase
{
    // Where the bundle's classes live
    protected function sourceDirectory(): string
    {
        return __DIR__ . '/../src';
    }

    // The namespace of those classes
    protected function sourceNamespace(): string
    {
        return 'c975L\GenealogyBundle';
    }

    // The legitimate exceptions, each with its reason
    protected function allowed(): array
    {
        $resolve = 'Called by ImportChecks::resolve() alone, which invalidates the tree cache once the answer is flushed';

        return [
            self::BULK_QUERY => [
                'c975L\GenealogyBundle\Gedcom\ImportChecks::join' => $resolve,
                'c975L\GenealogyBundle\Gedcom\ImportChecks::split' => $resolve,
                'c975L\GenealogyBundle\Gedcom\ImportChecks::dropHistory' => $resolve,
            ],
        ];
    }
}
