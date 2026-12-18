<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Attribute\Translate;

class Entry
{
    public function __construct(
        #[Translate]
        public ?string $title,
        public string $code = 'keep',
    ) {
    }
}
