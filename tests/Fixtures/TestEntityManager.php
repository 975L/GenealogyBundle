<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Fixtures;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\GenealogyBundle\Entity\Account;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Gedcom\GedcomParser;
use c975L\GenealogyBundle\Gedcom\RecordMapper;
use c975L\GenealogyBundle\Service\GenealogyDemoFixtureProvider;
use c975L\GenealogyBundle\Tests\Fixtures\Entity\TestUser;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Repository\RepositoryFactory;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;

// An entity manager on an in-memory database mapping the bundle's entities and a stand-in for the site's account, its schema created, its repositories plain ones since the bundle's own need the registry of a kernel
final class TestEntityManager
{
    public static function create(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2) . '/src/Entity', __DIR__ . '/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        $config->setRepositoryFactory(new class implements RepositoryFactory {
            /** @var array<string, EntityRepository<object>> */
            private array $repositories = [];

            public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
            {
                return $this->repositories[$entityName] ??= new EntityRepository($entityManager, $entityManager->getClassMetadata($entityName));
            }
        });
        // The site's account behind the contract the bundle names, as resolve_target_entities does in an application
        $eventManager = new EventManager();
        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(UserInterface::class, TestUser::class, []);
        $eventManager->addEventSubscriber($resolver);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);

        // The binary collation of the xref columns, MariaDB's name for a comparison that tells case apart
        $native = $connection->getNativeConnection();
        if ($native instanceof \Pdo\Sqlite) {
            $native->createCollation(Person::XREF_COLLATION, strcmp(...));
        }
        $entityManager = new EntityManager($connection, $config, $eventManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }

    // An entity manager holding the demo tree, a fictional family over four generations, its identity map emptied
    public static function withDemoTree(): EntityManager
    {
        $entityManager = self::create();
        foreach (new GenealogyDemoFixtureProvider(new GedcomParser(), new RecordMapper())->getDemoFixtures() as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $entityManager->clear();

        return $entityManager;
    }

    // The demo tree with the account of user 1 tied to its person "I1"
    public static function withTiedMember(): EntityManager
    {
        $entityManager = self::withDemoTree();
        $entityManager->persist(new Account()->setUserId(1)->setXref('I1'));
        $entityManager->flush();

        return $entityManager;
    }

    // A person of the tree stored, by their id in the genealogy software
    public static function person(EntityManagerInterface $entityManager, string $xref): Person
    {
        return $entityManager->getRepository(Person::class)->findOneBy(['xref' => $xref]) ?? throw new \LogicException(sprintf('No person "%s" in the test tree.', $xref));
    }
}
