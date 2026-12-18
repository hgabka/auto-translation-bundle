<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Attribute\Translate;
use Hgabka\AutoTranslationBundle\Attribute\TranslateCollection;

class Timeline
{
    /**
     * @param null|iterable<mixed> $entries
     * @param null|iterable<mixed> $others
     */
    public function __construct(
        #[Translate]
        public ?string $heading,
        #[TranslateCollection]
        public ?iterable $entries = [],
        public ?iterable $others = [],
    ) {
    }
}
