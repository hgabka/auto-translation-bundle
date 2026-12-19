<?php

namespace Hgabka\AutoTranslationBundle\Glossary;

/**
 * The terms the translations must use. The glossary integration implements it (the entries of the admin); without one the
 * providers work as before.
 */
interface GlossaryProviderInterface
{
    /**
     * @param null|string $from the locale of the texts, null: not known, the terms of every source language are returned
     * @param string      $to   the locale of the translation
     *
     * @return array<string, string> source term => target term
     */
    public function getEntries(?string $from, string $to): array;
}
