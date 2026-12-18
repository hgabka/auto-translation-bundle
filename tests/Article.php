<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Attribute\Translate;
use Hgabka\AutoTranslationBundle\Format;

class Article
{
    #[Translate]
    public ?string $title = null;

    public ?string $slug = 'keep-me';

    #[Translate(Format::Html)]
    protected ?string $body = null;

    public function __construct(?string $title, ?string $body)
    {
        $this->title = $title;
        $this->body = $body;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }
}
