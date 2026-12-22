<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;

/**
 * OpenAI (Chat Completions). Options: api_key, model (required), instructions, base_url (also for compatible
 * services), locale_map, timeout.
 */
final class OpenAiClient extends AbstractLlmClient
{
    public function getName(): string
    {
        return 'openai';
    }

    public function getLabel(): string
    {
        return 'OpenAI';
    }

    /**
     * @throws TranslationException
     */
    protected function complete(string $system, string $user): string
    {
        $data = $this->requestJson('POST', ($this->options['base_url'] ?? 'https://api.openai.com') . '/v1/chat/completions', [
            'headers' => ['Authorization' => 'Bearer ' . $this->options['api_key']],
            'json' => [
                'model' => $this->options['model'],
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
                'response_format' => ['type' => 'json_object'],
            ],
            'timeout' => (float) ($this->options['timeout'] ?? 120),
        ]);

        $choice = $data['choices'][0] ?? [];
        if ('length' === ($choice['finish_reason'] ?? null)) {
            throw new TranslationException('The answer of OpenAI was cut off: translate less at once.');
        }
        $text = $choice['message']['content'] ?? null;
        if (!is_string($text) || '' === $text) {
            throw new TranslationException('OpenAI did not answer with text.');
        }

        return $text;
    }
}
