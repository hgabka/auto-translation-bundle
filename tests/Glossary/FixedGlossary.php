<?php

namespace Hgabka\AutoTranslationBundle\Tests\Glossary;

use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;

final class FixedGlossary implements GlossaryProviderInterface
{
    /**
     * @param array<string, string> $entries
     */
    public function __construct(public array $entries = [])
    {
    }

    public function getEntries(?string $from, string $to): array
    {
        return $this->entries;
    }
}
