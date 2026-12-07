<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Controller\Management;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\GenealogyBundle\Controller\Management\GenealogyNewsCrudController;
use c975L\GenealogyBundle\Entity\NewsItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

// The link of a news suggests a value its own constraint accepts, the one a person or a film filling it in types
class GenealogyNewsCrudControllerTest extends TestCase
{
    // The placeholder of the link is a valid link of a news
    public function testUrlPlaceholderPassesTheEntityConstraint(): void
    {
        $controller = new GenealogyNewsCrudController($this->createStub(ConfigServiceInterface::class), $this->createStub(TranslatorInterface::class));
        $fields = array_filter(iterator_to_array($controller->configureFields(Crud::PAGE_NEW), false), static fn (FieldInterface $field): bool => 'url' === $field->getAsDto()->getProperty());
        $placeholder = array_values($fields)[0]->getAsDto()->getFormTypeOption('attr.placeholder');

        self::assertIsString($placeholder);

        $news = new NewsItem()->setDate(new \DateTimeImmutable('today'))->setContent('item-1')->setUrl($placeholder);
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($news);

        self::assertCount(0, $violations);
    }
}
