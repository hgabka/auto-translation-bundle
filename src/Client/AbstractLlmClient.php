<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;
use JsonException;

use const ARRAY_FILTER_USE_KEY;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * A language model translates the texts as a JSON list: the prompt keeps the markup and the order. Common option:
 * instructions (extra rules of the project: tone, terms that stay as they are, ...).
 */
abstract class AbstractLlmClient extends AbstractClient
{
    /** a glossary up to this size goes whole into the prompt, of a larger one only the terms found in the texts */
    private const int WHOLE_GLOSSARY = 100;

    /**
     * @throws JsonException
     * @throws TranslationException
     */
    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
    {
        $translated = [];
        foreach ($this->chunk($texts, 40, 6000) as $chunk) {
            $answer = $this->complete($this->systemPrompt($from, $to, $format, count($chunk), $this->terms($chunk, $from, $to)), json_encode(['strings' => array_values($chunk)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $results = $this->parse($answer, count($chunk));
            foreach (array_keys($chunk) as $position => $index) {
                $translated[$index] = $results[$position];
            }
        }
        ksort($translated);

        return array_values($translated);
    }

    /**
     * @param list<array<string, mixed>>|string $user the text, or the content blocks of the provider
     *
     * @return string the text of the answer of the model
     */
    abstract protected function complete(string $system, array|string $user): string;

    /**
     * @param array<string, string> $terms the terms of the glossary that occur in the texts
     */
    protected function systemPrompt(?string $from, string $to, Format $format, int $count, array $terms = []): string
    {
        $prompt = sprintf(
            'You are a professional translator of website content. Translate every string of the "strings" list in the user message %sinto the language "%s". '
            . 'Translate only what a visitor reads: keep URLs, e-mail addresses, numbers and placeholders (like %%name%% or {{ name }}) as they are. '
            . 'Keep the spaces and line breaks at the start and the end of a string. Do not explain anything and do not add or remove strings. '
            . 'Answer with a JSON object {"translations": [...]} holding exactly %d strings in the order of the input, and nothing else.',
            null === $from ? '' : sprintf('from the language "%s" ', $from),
            $to,
            $count,
        );
        if (Format::Html === $format) {
            $prompt .= ' The strings are HTML: keep every tag, attribute and entity unchanged, and translate only the text between the tags (and the alt, title and placeholder attributes).';
        }
        if (!empty($this->options['keep'])) {
            $prompt .= ' Never translate these terms, keep them exactly as they are: ' . implode(', ', array_map(static fn (mixed $term): string => '"' . $term . '"', $this->options['keep'])) . '.';
        }
        if ([] !== $terms) {
            $prompt .= ' Use these translations of the glossary (change only their form as the grammar needs it): '
                . implode(', ', array_map(static fn (int|string $source, string $target): string => sprintf('"%s" => "%s"', $source, $target), array_keys($terms), $terms)) . '.';
        }
        if (!empty($this->options['instructions'])) {
            $prompt .= ' Further rules: ' . $this->options['instructions'];
        }

        return $prompt;
    }

    /**
     * A large glossary would make every request expensive: only the terms that occur in the texts go to the model. A small
     * one goes whole, because an inflected word does not always contain its term ("kutya", "kutyám").
     *
     * @param array<int, string> $texts
     *
     * @return array<string, string>
     */
    private function terms(array $texts, ?string $from, string $to): array
    {
        $entries = $this->glossary?->getEntries($from, $to) ?? [];
        if (count($entries) <= self::WHOLE_GLOSSARY) {
            return $entries;
        }
        $haystack = implode("\n", $texts);

        return array_filter(
            $entries,
            static fn (int|string $source): bool => false !== mb_stripos($haystack, (string) $source),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @throws TranslationException
     *
     * @return list<string>
     */
    private function parse(string $answer, int $expected): array
    {
        $json = trim($answer);
        // some models wrap the JSON in a code block
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $json, $matches)) {
            $json = $matches[1];
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new TranslationException(sprintf('The answer of "%s" is not valid JSON.', $this->getName()), 0, $e);
        }

        $list = is_array($data) ? ($data['translations'] ?? null) : null;
        if (!is_array($list) || !array_is_list($list) || count($list) !== $expected || array_filter($list, static fn (mixed $item): bool => !is_string($item))) {
            throw new TranslationException(sprintf('"%s" did not return exactly %d translated strings.', $this->getName(), $expected));
        }

        return $list;
    }
}
