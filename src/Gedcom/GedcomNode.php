<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\GenealogyBundle\Gedcom;

// One line of a GEDCOM file and the lines nested under it, its CONC and CONT continuations already folded into its value
final class GedcomNode
{
    /** @var list<GedcomNode> */
    public array $children = [];

    public function __construct(
        public readonly string $tag,
        public string $value = '',
        public readonly ?string $xref = null,
    ) {
    }

    // The first child carrying this tag, null when there is none
    public function first(string $tag): ?self
    {
        foreach ($this->children as $child) {
            if ($tag === $child->tag) {
                return $child;
            }
        }

        return null;
    }

    // Every child carrying this tag, in the file's order
    /** @return list<GedcomNode> */
    public function all(string $tag): array
    {
        return array_values(array_filter($this->children, static fn (self $child): bool => $tag === $child->tag));
    }

    // The value of the first child carrying this tag, null when there is none or it is empty
    public function valueOf(string $tag): ?string
    {
        $value = trim($this->first($tag)->value ?? '');

        return '' !== $value ? $value : null;
    }

    // The record this node points to, "@I0001@" giving "I0001", null when the value is no pointer
    public function pointer(): ?string
    {
        return 1 === preg_match('/^@([^@]+)@$/', trim($this->value), $matches) ? $matches[1] : null;
    }
}
