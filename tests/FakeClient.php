<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Client\TranslationClientInterface;
use Hgabka\AutoTranslationBundle\Format;

/** A client that "translates" by wrapping the text: easy to see what went through it. */
final class FakeClient implements TranslationClientInterface
{
    /** @var list<array{list<string>, ?string, string, Format}> */
    public array $calls = [];

    public function __construct(private readonly string $name = 'fake', private readonly bool $blank = false, private readonly bool $configured = true)
    {
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return ucfirst($this->name);
    }

    public function supportsLanguage(string $locale): bool
    {
        return true;
    }

    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
    {
        $this->calls[] = [$texts, $from, $to, $format];

        return array_map(fn (string $text): string => $this->blank ? '' : '[' . $to . ']' . $text, $texts);
    }
}
