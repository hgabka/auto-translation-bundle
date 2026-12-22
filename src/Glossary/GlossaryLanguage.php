<?php

namespace Hgabka\AutoTranslationBundle\Glossary;

/**
 * A glossary belongs to languages, not to their regional variants: "en_GB" and "en" share one.
 */
final readonly class GlossaryLanguage
{
    public static function code(string $locale): string
    {
        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);

        return 'no' === $language ? 'nb' : $language;
    }
}
