<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests;

use c975L\GenealogyBundle\c975LGenealogyBundle;
use c975L\GenealogyBundle\Gedcom\GedcomImporter;
use c975L\GenealogyBundle\Management\MenuProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

class c975LGenealogyBundleTest extends TestCase
{
    // Loaded the way the kernel does, which also checks that config/services.yaml parses and wires
    public function testLoadExtensionImportsServicesYaml(): void
    {
        $container = new ContainerBuilder();
        new c975LGenealogyBundle()->getContainerExtension()->load([], $container);

        $this->assertTrue($container->hasDefinition(MenuProvider::class));
        $this->assertTrue($container->hasDefinition(GedcomImporter::class));
    }

    // A value object missing from the "exclude" of config/services.yaml breaks the container of the consuming site
    public function testNoServiceAsksForAValueAutowiringCannotGive(): void
    {
        $container = new ContainerBuilder();
        new c975LGenealogyBundle()->getContainerExtension()->load([], $container);

        $unresolved = [];
        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass() ?? $id;
            if ($definition->isAbstract() || !$definition->isAutowired() || !str_starts_with($class, 'c975L\\GenealogyBundle\\') || !class_exists($class)) {
                continue;
            }

            $unresolved = [...$unresolved, ...$this->unresolvedParameters($container, $definition, $class)];
        }

        $this->assertSame([], $unresolved);
    }

    // The constructor parameters of a service autowiring cannot give: a scalar nothing configures, or a class of the bundle left out of the services
    /**
     * @param class-string $class
     *
     * @return list<string>
     */
    private function unresolvedParameters(ContainerBuilder $container, Definition $definition, string $class): array
    {
        $unresolved = [];
        foreach (new \ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $given = $parameter->isOptional()
                || [] !== $parameter->getAttributes(Autowire::class, \ReflectionAttribute::IS_INSTANCEOF)
                || \array_key_exists('$' . $parameter->getName(), $definition->getArguments());
            $missing = !$type instanceof \ReflectionNamedType || $type->isBuiltin()
                || (str_starts_with($type->getName(), 'c975L\\GenealogyBundle\\') && !$container->has($type->getName()));
            if ($missing && !$given) {
                $unresolved[] = $class . '::$' . $parameter->getName();
            }
        }

        return $unresolved;
    }

    public function testGetPathReturnsTheBundleRootDirectory(): void
    {
        $this->assertSame(\dirname(__DIR__), new c975LGenealogyBundle()->getPath());
    }
}
