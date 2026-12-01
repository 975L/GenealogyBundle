<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

// The GEDCOM sent from the back office, exported by the genealogy software, or the GEDZIP carrying it with its media
class GedcomImportType extends AbstractType
{
    // Largest file accepted, a GEDZIP carrying the media of a family archive; the server's own upload limit may stop it before
    public const string MAX_SIZE = '512M';

    // The types a GEDZIP is guessed as
    public const array ZIP_TYPES = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];

    // The types a .ged is guessed as, libmagic naming GEDCOM only a file that starts with its header: the parser judges the content
    public const array TYPES = ['text/plain', 'application/octet-stream', 'text/vnd.familysearch.gedcom', 'text/gedcom', 'application/x-gedcom'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'label.genealogy_gedcom_file',
                'help' => 'label.genealogy_gedcom_file_help',
                'attr' => ['accept' => '.ged,.zip'],
                'constraints' => [
                    new NotNull(),
                    new File(maxSize: self::MAX_SIZE, extensions: ['ged' => self::TYPES, 'zip' => self::ZIP_TYPES]),
                ],
            ])
            ->add('force', CheckboxType::class, [
                'label' => 'label.genealogy_gedcom_force',
                'help' => 'label.genealogy_gedcom_force_help',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'genealogy']);
    }
}
