<?php

namespace Hgabka\ExportBundle\Writer;

/**
 * Children in exactly this order inside one element, the same tag as many times as needed:
 * new XmlSequence([['Photo' => 'a.jpg'], ['Video' => 'b.mp4'], ['Photo' => 'c.jpg']]).
 *
 * A plain list cannot say this: it repeats the element that holds it.
 */
final readonly class XmlSequence
{
    /**
     * @param list<array<string, mixed>> $items each one: tag => value (more tags of one item stay together)
     */
    public function __construct(public array $items)
    {
    }
}
