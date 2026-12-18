<?php

namespace Hgabka\AutoTranslationBundle\Attribute;

use Attribute;

/**
 * Marks a property that holds other objects (a collection or an array of the entries of a page part): the objects
 * are translated as well, by their own #[Translate] properties and translators.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class TranslateCollection
{
}
