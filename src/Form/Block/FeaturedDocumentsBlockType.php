<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Form\Block;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;

// The "data" sub-form of the "genealogy_featured_documents" kind: the documents of the media folder put forward, introduced by a title and a text, each by its path and the caption it is shown with
class FeaturedDocumentsBlockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('items', CollectionType::class, [
            'label' => 'label.genealogy_block_featured_items',
            'entry_type' => FeaturedDocumentType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'prototype' => true,
        ]);
    }

    // The title and the text introducing the documents, with their options, come from the parent type
    public function getParent(): string
    {
        return TitleBlockType::class;
    }
}
