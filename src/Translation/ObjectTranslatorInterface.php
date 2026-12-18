<?php

namespace Hgabka\AutoTranslationBundle\Translation;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Tells what is translatable in an object (a page, a page part, any entity). Implement it for a class whose texts
 * the attributes and the configuration cannot describe (a JSON field, a collection, a computed value); it is
 * registered by autoconfiguration. Every translator that supports an object contributes to it.
 */
#[AutoconfigureTag('hgabka_auto_translation.object_translator')]
interface ObjectTranslatorInterface
{
    public function supports(object $object): bool;

    /**
     * The texts of the object as segments. Other objects can be yielded too (the page parts of a page, the items
     * of a collection): they are translated the same way.
     *
     * @return iterable<object|Segment>
     */
    public function extract(object $object): iterable;
}
