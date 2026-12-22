<?php

namespace Hgabka\AutoTranslationBundle\Glossary;

/**
 * The TSV/CSV form of a glossary: the source term and the target term in a line.
 */
final readonly class GlossaryFile
{
    /**
     * @return array<string, string> source term => target term
     */
    public static function parse(string $content): array
    {
        $entries = [];
        // the byte order mark of the spreadsheet programs is not part of the first term
        foreach (preg_split('/\R/u', preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? '') ?: [] as $line) {
            $columns = str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line, ',', '"', '');
            $source = trim((string) ($columns[0] ?? ''));
            $translation = trim((string) ($columns[1] ?? ''));
            if ('' !== $source && '' !== $translation) {
                $entries[$source] = $translation;
            }
        }

        return $entries;
    }
}
