<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;

use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * Google Cloud Translation (Basic, v2). Options: api_key, base_url, locale_map, timeout.
 */
final class GoogleClient extends AbstractClient
{
    public function getName(): string
    {
        return 'google';
    }

    public function getLabel(): string
    {
        return 'Google Translate';
    }

    /**
     * @throws TranslationException
     */
    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
    {
        $translated = [];
        foreach ($this->chunk($texts, 100, 20000) as $chunk) {
            $body = ['q' => array_values($chunk), 'target' => $this->languageCode($to), 'format' => $format->value];
            if (null !== $from) {
                $body['source'] = $this->languageCode($from);
            }

            $data = $this->requestJson('POST', ($this->options['base_url'] ?? 'https://translation.googleapis.com') . '/language/translate/v2', [
                'headers' => ['X-goog-api-key' => $this->options['api_key']],
                'json' => $body,
            ]);

            $results = $data['data']['translations'] ?? null;
            if (!is_array($results) || count($results) !== count($chunk)) {
                throw new TranslationException('Google did not return a translation for every text.');
            }
            foreach (array_keys($chunk) as $position => $index) {
                $text = (string) ($results[$position]['translatedText'] ?? '');
                // the plain text answer comes with HTML entities (&#39;)
                $translated[$index] = Format::Text === $format ? html_entity_decode($text, ENT_QUOTES | ENT_HTML5) : $text;
            }
        }
        ksort($translated);

        return array_values($translated);
    }
}
