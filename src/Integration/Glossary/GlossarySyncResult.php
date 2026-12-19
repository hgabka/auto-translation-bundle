<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary;

final readonly class GlossarySyncResult
{
    /**
     * @param list<string>          $updated the language pairs sent to DeepL (e.g. "hu > en")
     * @param list<string>          $deleted the language pairs removed from DeepL
     * @param array<string, string> $errors  language pair => the message of DeepL
     */
    public function __construct(
        public array $updated = [],
        public array $deleted = [],
        public array $errors = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return [] === $this->errors;
    }
}
