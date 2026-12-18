<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Attribute\Translate;

final class SpecialArticle extends Article
{
    #[Translate]
    private string $teaser = 'teaser';

    public function getTeaser(): string
    {
        return $this->teaser;
    }
}
