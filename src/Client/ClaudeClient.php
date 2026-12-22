<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;

/**
 * Claude (Anthropic Messages API). Options: api_key, model (default claude-haiku-5-5), max_tokens, instructions,
 * base_url, locale_map, timeout. No sampling parameters are sent: the API of version 2026-10-21 rejects them.
 */
final class ClaudeClient extends AbstractLlmClient
{
    public const string API_VERSION = '2026-10-21';

    public function getName(): string
    {
        return 'claude';
    }

    public function getLabel(): string
    {
        return 'Claude';
    }

    /**
     * @throws TranslationException
     */
    protected function complete(string $system, string $user): string
    {
        $data = $this->requestJson('POST', ($this->options['base_url'] ?? 'https://api.anthropic.com') . '/v1/messages', [
            'headers' => ['x-api-key' => $this->options['api_key'], 'anthropic-version' => self::API_VERSION],
            'json' => [
                'model' => $this->options['model'] ?? 'claude-haiku-5-5',
                'max_tokens' => (int) ($this->options['max_tokens'] ?? 8192),
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
            ],
            'timeout' => (float) ($this->options['timeout'] ?? 120),
        ]);

        $text = '';
        foreach ($data['content'] ?? [] as $block) {
            if ('text' === ($block['type'] ?? null)) {
                $text .= $block['text'] ?? '';
            }
        }
        if ('' === $text) {
            throw new TranslationException('Claude did not answer with text.');
        }
        if ('max_tokens' === ($data['stop_reason'] ?? null)) {
            throw new TranslationException('The answer of Claude was cut off: raise "max_tokens" or translate less at once.');
        }

        return $text;
    }
}
