<?php

namespace Hgabka\AutoTranslationBundle\Attribute;

use Attribute;
use Hgabka\AutoTranslationBundle\Format;

/**
 * Marks a string property of an entity (a page, a page part, ...) as translatable text.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Translate
{
    public function __construct(public Format $format = Format::Text)
    {
    }
}
