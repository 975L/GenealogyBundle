<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Book;

use c975L\GenealogyBundle\Entity\Event;
use c975L\GenealogyBundle\Entity\Person;
use c975L\GenealogyBundle\Enum\Sex;
use c975L\GenealogyBundle\Twig\GenealogyExtension;
use Symfony\Contracts\Translation\TranslatorInterface;

// Tells a person's life in sentences, as a genealogy report reads: birth, trade, death, burial, parents and unions
class BookNarrator
{
    private const string DOMAIN = 'genealogy_book';

    // The person's own events told, in this order, each by its sentence
    private const array EVENTS = ['BIRT' => 'book.born', 'OCCU' => 'book.occupation', 'DEAT' => 'book.died', 'BURI' => 'book.buried'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly GenealogyExtension $genealogyExtension,
    ) {
    }

    // The sentences of a person's life, their parents named when the reader does not already know them
    public function life(Person $person, FamilyTree $tree, bool $withParents): string
    {
        $sex = Sex::Female === $person->getSex() ? 'F' : 'M';
        $sentences = [];
        foreach (self::EVENTS as $kind => $key) {
            $event = $person->getEvent($kind);
            if (null !== $event && ('OCCU' !== $kind || null !== $event->getValue())) {
                $sentences[] = $this->trans($key, ['sex' => $sex, 'occupation' => self::lowerFirst((string) $event->getValue()), 'when' => $this->when($event), 'where' => $this->where($event)]);
            }
        }

        $parents = array_values(array_filter([$person->getFather(), $person->getMother()]));
        if ($withParents && [] !== $parents) {
            $names = $this->names($parents);
            $sentences[] = $this->trans('book.child_of', ['sex' => $sex, 'parents' => $names, 'vowel' => self::vowel($names)]);
        }

        foreach ($tree->unions($person) as $union) {
            if (null !== $union['spouse']) {
                $sentences[] = $this->union($sex, $union['spouse'], $union['family']->getEvent('MARR'), $union['family']->getEvent('DIV'));
            }
        }

        return implode(' ', $sentences);
    }

    // The name as every page and document writes it, "Louis MARTIN"
    public function name(Person $person): string
    {
        return $person->getFullName();
    }

    // Whether a text starts with a vowel, "yes" or "no", for a language eliding the word before it ("d'Émile" in French)
    public static function vowel(string $text): string
    {
        return 1 === preg_match('/^[aeiouyàâäéèêëîïôöùûüÿ]/iu', $text) ? 'yes' : 'no';
    }

    // Several names joined, "A and B"
    /** @param list<Person> $people */
    public function names(array $people): string
    {
        $names = array_map($this->name(...), $people);
        $last = array_pop($names);

        return [] === $names ? (string) $last : $this->trans('book.and', ['first' => implode(', ', $names), 'second' => (string) $last]);
    }

    // "Ingénieur" read inside a sentence as "ingénieur", an acronym such as "SNCF" left as it is
    private static function lowerFirst(string $text): string
    {
        $second = mb_substr($text, 1, 1);

        return $second === mb_strtolower($second) ? mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1) : $text;
    }

    private function union(string $sex, Person $spouse, ?Event $marriage, ?Event $divorce): string
    {
        $sentence = null !== $marriage
            ? $this->trans('book.married', ['sex' => $sex, 'spouse' => $this->name($spouse), 'when' => $this->when($marriage), 'where' => $this->where($marriage)])
            : $this->trans('book.partner', ['sex' => $sex, 'spouse' => $this->name($spouse)]);
        if (null !== $divorce) {
            $sentence .= ' ' . $this->trans('book.divorced', ['when' => $this->when($divorce), 'where' => $this->where($divorce)]);
        }

        return $sentence;
    }

    // " on 2 October 1944", " in 1944", " about 1850", or nothing for an undated event
    private function when(Event $event): string
    {
        if (null === $event->getYear()) {
            return '';
        }

        $key = match (true) {
            null !== $event->getQualifier() => 'book.date',
            null !== $event->getDay() => 'book.on',
            default => 'book.in',
        };

        return ' ' . $this->trans($key, ['date' => $this->genealogyExtension->date($event)]);
    }

    private function where(Event $event): string
    {
        return null !== $event->getPlace() ? ' ' . $this->trans('book.at', ['place' => $event->getPlace()->getName()]) : '';
    }

    /** @param array<string, string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, self::DOMAIN);
    }
}
