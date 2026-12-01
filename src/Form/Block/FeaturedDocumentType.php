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
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

// One entry of FeaturedDocumentsBlockType's "items": a file of the media folder, given by its path as the documents list it, and its caption
class FeaturedDocumentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('path', TextType::class, [
                'label' => 'label.genealogy_block_featured_path',
                'help' => 'label.genealogy_block_featured_path_help',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 500)],
            ])
            ->add('label', TextType::class, [
                'label' => 'label.genealogy_block_featured_label',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'translation_domain' => 'genealogy',
        ]);
    }
}
