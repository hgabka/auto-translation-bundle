<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryLanguage;

/**
 * Options: api_key (a key ending with ":fx" is a free one), formality, glossary_id, glossary_name, base_url, locale_map, timeout.
 *
 * The glossaries are the multilingual ones of DeepL (v3): one glossary holds a dictionary for every language pair.
 */
final class DeeplClient extends AbstractClient
{
    public const string DEFAULT_GLOSSARY_NAME = 'hgabka-website';
    private const array TARGET_DEFAULTS = ['en' => 'EN-GB', 'pt' => 'PT-PT', 'zh' => 'ZH-HANS', 'no' => 'NB'];

    private const array LANGUAGES = [
        'AR', 'BG', 'CS', 'DA', 'DE', 'EL', 'EN', 'ES', 'ET', 'FI', 'FR', 'HU', 'ID', 'IT', 'JA', 'KO', 'LT', 'LV',
        'NB', 'NL', 'PL', 'PT', 'RO', 'RU', 'SK', 'SL', 'SV', 'TR', 'UK', 'ZH',
    ];

    /** @var null|array{id: string, pairs: list<array{from: string, to: string}>}|false null: not asked yet, false: there is none */
    private array|false|null $remoteGlossary = null;

    public function getName(): string
    {
        return 'deepl';
    }

    public function getLabel(): string
    {
        return 'DeepL';
    }

    public function supportsLanguage(string $locale): bool
    {
        return in_array(strtoupper(explode('-', $this->sourceCode($locale))[0]), self::LANGUAGES, true);
    }

    /**
     * @throws TranslationException
     */
    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
    {
        $glossaryId = $this->glossaryIdFor($from, $to);
        $translated = [];
        foreach ($this->chunk($texts, 40, 30000) as $chunk) {
            $body = ['text' => array_values($chunk), 'target_lang' => $this->targetCode($to)];
            if (null !== $from) {
                $body['source_lang'] = $this->sourceCode($from);
            }
            if (Format::Html === $format) {
                $body['tag_handling'] = 'html';
            }
            if (!empty($this->options['formality'])) {
                $body['formality'] = $this->options['formality'];
            }
            if (null !== $glossaryId) {
                $body['glossary_id'] = $glossaryId;
            }

            $data = $this->requestJson('POST', $this->baseUrl() . '/v2/translate', [
                'headers' => $this->authHeaders(),
                'json' => $body,
            ]);

            $results = $data['translations'] ?? null;
            if (!is_array($results) || count($results) !== count($chunk)) {
                throw new TranslationException('DeepL did not return a translation for every text.');
            }
            foreach (array_keys($chunk) as $position => $index) {
                $translated[$index] = (string) ($results[$position]['text'] ?? '');
            }
        }
        ksort($translated);

        return array_values($translated);
    }

    /**
     * Creates a glossary of one language pair. To translate with it set its id as the "glossary_id" option.
     *
     * @param array<string, string> $entries source term => target term
     *
     * @throws TranslationException
     */
    public function createGlossary(string $name, string $from, string $to, array $entries): string
    {
        return $this->createMultilingualGlossary($name, [['from' => $this->glossaryCode($from), 'to' => $this->glossaryCode($to), 'entries' => $entries]]);
    }

    /**
     * @param list<array{from: string, to: string, entries: array<string, string>}> $dictionaries
     *
     * @throws TranslationException
     */
    public function createMultilingualGlossary(string $name, array $dictionaries): string
    {
        if ([] === $dictionaries) {
            throw new TranslationException('A glossary needs at least one entry.');
        }

        $data = $this->requestJson('POST', $this->baseUrl() . '/v3/glossaries', [
            'headers' => $this->authHeaders(),
            'json' => ['name' => $name, 'dictionaries' => array_map(fn (array $dictionary): array => $this->dictionary($dictionary['from'], $dictionary['to'], $dictionary['entries']), $dictionaries)],
        ]);
        $this->forgetGlossary();

        $id = $data['glossary_id'] ?? null;
        if (!is_string($id) || '' === $id) {
            throw new TranslationException('DeepL did not return the id of the glossary.');
        }

        return $id;
    }

    /**
     * Replaces the dictionary of a language pair, or creates it.
     *
     * @param array<string, string> $entries
     *
     * @throws TranslationException
     */
    public function replaceDictionary(string $id, string $from, string $to, array $entries): void
    {
        $this->requestJson('PUT', $this->glossaryUrl($id) . '/dictionaries', [
            'headers' => $this->authHeaders(),
            'json' => $this->dictionary($from, $to, $entries),
        ]);
        $this->forgetGlossary();
    }

    /**
     * @throws TranslationException
     */
    public function deleteDictionary(string $id, string $from, string $to): void
    {
        $this->requestJson('DELETE', $this->glossaryUrl($id) . '/dictionaries', [
            'headers' => $this->authHeaders(),
            'query' => ['source_lang' => $from, 'target_lang' => $to],
        ]);
        $this->forgetGlossary();
    }

    /**
     * @throws TranslationException
     *
     * @return list<array{id: string, name: string, from: string, to: string, entries: int}> a row for every dictionary
     */
    public function listGlossaries(): array
    {
        $rows = [];
        foreach ($this->fetchGlossaries() as $glossary) {
            foreach ($glossary['dictionaries'] ?? [] as $dictionary) {
                $rows[] = [
                    'id' => (string) ($glossary['glossary_id'] ?? ''),
                    'name' => (string) ($glossary['name'] ?? ''),
                    'from' => strtolower((string) ($dictionary['source_lang'] ?? '')),
                    'to' => strtolower((string) ($dictionary['target_lang'] ?? '')),
                    'entries' => (int) ($dictionary['entry_count'] ?? 0),
                ];
            }
        }

        return $rows;
    }

    /**
     * @throws TranslationException
     */
    public function deleteGlossary(string $id): void
    {
        $this->requestJson('DELETE', $this->glossaryUrl($id), ['headers' => $this->authHeaders()]);
        $this->forgetGlossary();
    }

    public function getGlossaryName(): string
    {
        return (string) ($this->options['glossary_name'] ?? self::DEFAULT_GLOSSARY_NAME);
    }

    public function getConfiguredGlossaryId(): ?string
    {
        return empty($this->options['glossary_id']) ? null : (string) $this->options['glossary_id'];
    }

    /**
     * The glossary of the site: the one of the "glossary_id" option, without it the one with the "glossary_name".
     *
     * @throws TranslationException
     *
     * @return null|array{id: string, pairs: list<array{from: string, to: string}>}
     */
    public function findGlossary(): ?array
    {
        if (null === $this->remoteGlossary) {
            $this->remoteGlossary = false;
            $id = $this->getConfiguredGlossaryId();
            foreach ($this->fetchGlossaries() as $glossary) {
                if (null === $id ? ($glossary['name'] ?? null) === $this->getGlossaryName() : ($glossary['glossary_id'] ?? null) === $id) {
                    $pairs = [];
                    foreach ($glossary['dictionaries'] ?? [] as $dictionary) {
                        $pairs[] = ['from' => strtolower((string) ($dictionary['source_lang'] ?? '')), 'to' => strtolower((string) ($dictionary['target_lang'] ?? ''))];
                    }
                    $this->remoteGlossary = ['id' => (string) ($glossary['glossary_id'] ?? ''), 'pairs' => $pairs];

                    break;
                }
            }
        }

        return $this->remoteGlossary ?: null;
    }

    public function forgetGlossary(): void
    {
        $this->remoteGlossary = null;
    }

    /**
     * The glossary of a translation. With the glossary integration it is sent only if it has a dictionary for the language
     * pair (DeepL refuses the request otherwise); without it the configured id is sent as it is.
     *
     * @throws TranslationException
     */
    private function glossaryIdFor(?string $from, string $to): ?string
    {
        $configured = $this->getConfiguredGlossaryId();
        if (null === $this->glossary) {
            return $configured;
        }
        // DeepL chooses the dictionary by the source language; nothing is asked if the glossary is not used at all
        if (null === $from || (null === $configured && [] === $this->glossary->getEntries($from, $to))) {
            return null;
        }

        $glossary = $this->findGlossary();
        $pair = ['from' => $this->glossaryCode($from), 'to' => $this->glossaryCode($to)];

        return null !== $glossary && in_array($pair, $glossary['pairs'], true) ? $glossary['id'] : null;
    }

    private function glossaryCode(string $locale): string
    {
        return GlossaryLanguage::code($this->languageCode($locale));
    }

    /**
     * @param array<string, string> $entries
     *
     * @throws TranslationException
     *
     * @return array{source_lang: string, target_lang: string, entries: string, entries_format: string}
     */
    private function dictionary(string $from, string $to, array $entries): array
    {
        if ([] === $entries) {
            throw new TranslationException('A glossary needs at least one entry.');
        }
        $tsv = [];
        foreach ($entries as $source => $target) {
            $tsv[] = $source . "\t" . $target;
        }

        return ['source_lang' => $from, 'target_lang' => $to, 'entries' => implode("\n", $tsv), 'entries_format' => 'tsv'];
    }

    /**
     * @throws TranslationException
     *
     * @return list<array<string, mixed>>
     */
    private function fetchGlossaries(): array
    {
        $data = $this->requestJson('GET', $this->baseUrl() . '/v3/glossaries', ['headers' => $this->authHeaders()]);

        return array_values($data['glossaries'] ?? []);
    }

    private function glossaryUrl(string $id): string
    {
        return $this->baseUrl() . '/v3/glossaries/' . rawurlencode($id);
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(): array
    {
        return ['Authorization' => 'DeepL-Auth-Key ' . $this->options['api_key']];
    }

    private function baseUrl(): string
    {
        if (!empty($this->options['base_url'])) {
            return rtrim((string) $this->options['base_url'], '/');
        }

        return str_ends_with((string) $this->options['api_key'], ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
    }

    private function sourceCode(string $locale): string
    {
        return strtoupper(explode('-', $this->languageCode($locale))[0]);
    }

    private function targetCode(string $locale): string
    {
        $map = $this->options['locale_map'] ?? [];
        if (isset($map[$locale])) {
            return strtoupper((string) $map[$locale]);
        }

        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);
        $code = strtoupper(str_replace('_', '-', $locale));

        // a region given by the application (en_US) is a valid target of DeepL, the bare language gets the default
        return str_contains($code, '-') ? $code : self::TARGET_DEFAULTS[$language] ?? strtoupper($language);
    }
}
