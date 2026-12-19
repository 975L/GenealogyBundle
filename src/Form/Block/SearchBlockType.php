<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Form\Block;

use c975L\UiBundle\Form\Block\AbstractBlockType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

// The "data" sub-form of the "genealogy_search" kind: the search is the bundle's own page, the block only says what the field is introduced with
class SearchBlockType extends AbstractBlockType
{
    protected const string TRANSLATION_DOMAIN = 'genealogy';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'label.genealogy_block_search_title',
                'required' => false,
            ])
            ->add('placeholder', TextType::class, [
                'label' => 'label.genealogy_block_search_placeholder',
                'required' => false,
            ]);
    }
}
