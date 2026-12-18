<?php

namespace Hgabka\AutoTranslationBundle\Event;

use Hgabka\AutoTranslationBundle\Translation\TranslationResult;

/**
 * Dispatched when the translations are set on the object (it is not saved yet).
 */
final readonly class AfterTranslateEvent
{
    public function __construct(
        public object $object,
        public TranslationResult $result,
    ) {
    }
}
