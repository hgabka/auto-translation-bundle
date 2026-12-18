<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;

/**
 * Options: api_key (a key ending with ":fx" is a free one), formality, glossary_id, base_url, locale_map, timeout.
 */
final class DeeplClient extends AbstractClient
{
    private const array TARGET_DEFAULTS = ['en' => 'EN-GB', 'pt' => 'PT-PT', 'zh' => 'ZH-HANS', 'no' => 'NB'];

    private const array LANGUAGES = [
        'AR', 'BG', 'CS', 'DA', 'DE', 'EL', 'EN', 'ES', 'ET', 'FI', 'FR', 'HU', 'ID', 'IT', 'JA', 'KO', 'LT', 'LV',
        'NB', 'NL', 'PL', 'PT', 'RO', 'RU', 'SK', 'SL', 'SV', 'TR', 'UK', 'ZH',
    ];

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

    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
    {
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
            if (!empty($this->options['glossary_id'])) {
                $body['glossary_id'] = $this->options['glossary_id'];
            }

            $data = $this->requestJson('POST', $this->baseUrl() . '/v2/translate', [
                'headers' => ['Authorization' => 'DeepL-Auth-Key ' . $this->options['api_key']],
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
