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
use c975L\UiBundle\Form\TrixEditorType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

// "data" sub-form for kinds drawing tree or media content: only an introductory title and text
class TitleBlockType extends AbstractBlockType
{
    protected const string TRANSLATION_DOMAIN = 'genealogy';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'label.genealogy_block_title',
                'required' => false,
            ])
            ->add('content', TrixEditorType::class, [
                'label' => 'label.genealogy_block_content',
                'required' => false,
            ]);
    }
}
