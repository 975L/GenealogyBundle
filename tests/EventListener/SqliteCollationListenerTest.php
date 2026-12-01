<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\EventListener;

use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\EventListener\SqliteCollationListener;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

// The xref collation is dropped on SQLite, where it does not exist, and kept on MariaDB
class SqliteCollationListenerTest extends TestCase
{
    public function testSqliteSchemaIsCreatedWithoutTheCollation(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2) . '/src/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        $eventManager = new EventManager();
        $eventManager->addEventListener(Events::loadClassMetadata, new SqliteCollationListener());
        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config, $eventManager);

        $sql = implode(';', new SchemaTool($entityManager)->getCreateSchemaSql([$entityManager->getClassMetadata(Person::class)]));

        $this->assertStringNotContainsString(Person::XREF_COLLATION, $sql);
        $this->assertArrayNotHasKey('collation', $entityManager->getClassMetadata(Person::class)->getFieldMapping('xref')->options ?? []);
    }

    public function testMariaDbKeepsTheCollation(): void
    {
        $metadata = $this->dispatch('pdo_mysql');

        $this->assertSame(Person::XREF_COLLATION, $metadata->getFieldMapping('xref')->options['collation'] ?? null);
    }

    // Loads the mapping of a person through the listener on a connection of the given driver
    private function dispatch(string $driver): ClassMetadata
    {
        $metadata = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2) . '/src/Entity'], true);
        $metadata->enableNativeLazyObjects(true);
        $classMetadata = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $metadata), $metadata)->getClassMetadata(Person::class);

        $connection = $this->createStub(Connection::class);
        $connection->method('getParams')->willReturn(['driver' => $driver]);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        new SqliteCollationListener()->loadClassMetadata(new LoadClassMetadataEventArgs($classMetadata, $entityManager));

        return $classMetadata;
    }
}
