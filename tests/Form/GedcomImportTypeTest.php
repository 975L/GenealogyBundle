<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Tests\Form;

use c975L\GenealogyBundle\Form\GedcomImportType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File as FileObject;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Validation;

class GedcomImportTypeTest extends TestCase
{
    // A .ged starting with a blank line, which libmagic does not name GEDCOM, passes the form as the parser would take it
    public function testAGedcomNotStartingWithItsHeaderIsAccepted(): void
    {
        $path = sys_get_temp_dir() . '/genealogy-' . bin2hex(random_bytes(4)) . '.ged';
        file_put_contents($path, "\n0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n1 NAME Item /One/\n0 TRLR\n");

        try {
            $violations = Validation::createValidator()->validate(new FileObject($path), new File(maxSize: GedcomImportType::MAX_SIZE, extensions: ['ged' => GedcomImportType::TYPES]));
        } finally {
            unlink($path);
        }

        $this->assertCount(0, $violations, (string) $violations);
    }
}
