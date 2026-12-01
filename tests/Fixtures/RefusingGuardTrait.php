<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\ConfigBundle\Mcp\McpGuard;
use Mcp\Server\Exception\ToolCallException;

// A guard refusing the role of the screen, the refusal expected from the tool called next
trait RefusingGuardTrait
{
    private function refusingGuard(): McpGuard
    {
        $guard = $this->createStub(McpGuard::class);
        $guard->method('role')->willThrowException(new ToolCallException('refused'));
        $this->expectException(ToolCallException::class);

        return $guard;
    }
}
