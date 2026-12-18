<?php

namespace Hgabka\AutoTranslationBundle\Translation;

use Closure;
use Hgabka\AutoTranslationBundle\Format;

/**
 * One text to translate, and what to do with its translation (usually: set it back on the object).
 */
final readonly class Segment
{
    /**
     * @param Closure(string): void $apply
     */
    public function __construct(
        public string $text,
        public Format $format,
        private Closure $apply,
        /** the object the text belongs to (the translated entities need saving) */
        public ?object $owner = null,
    ) {
    }

    public function apply(string $translated): void
    {
        ($this->apply)($translated);
    }
}
