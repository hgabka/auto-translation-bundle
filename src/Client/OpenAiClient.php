<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;

/**
 * OpenAI (Chat Completions). Options: api_key, model (required), instructions, base_url (also for compatible
 * services), locale_map, timeout.
 */
final class OpenAiClient extends AbstractLlmClient implements VisionClientInterface
{
    public function getName(): string
    {
        return 'openai';
    }

    public function getLabel(): string
    {
        return 'OpenAI';
    }

    public function describeImage(string $system, string $user, string $image, string $mimeType): string
    {
        return $this->complete($system, [
            ['type' => 'text', 'text' => $user],
            ['type' => 'image_url', 'image_url' => ['url' => sprintf('data:%s;base64,%s', $mimeType, base64_encode($image))]],
        ]);
    }

    /**
     * @param list<array<string, mixed>>|string $user
     *
     * @throws TranslationException
     */
    protected function complete(string $system, array|string $user): string
    {
        // the translations are asked for as JSON, the description of a picture is plain text
        $format = is_string($user) ? ['response_format' => ['type' => 'json_object']] : [];
        $data = $this->requestJson('POST', ($this->options['base_url'] ?? 'https://api.openai.com') . '/v1/chat/completions', [
            'headers' => ['Authorization' => 'Bearer ' . $this->options['api_key']],
            'json' => [
                'model' => $this->options['model'],
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            ] + $format,
            'timeout' => (float) ($this->options['timeout'] ?? 120),
        ]);

        $choice = $data['choices'][0] ?? [];
        if ('length' === ($choice['finish_reason'] ?? null)) {
            throw new TranslationException('The answer of OpenAI was cut off: send less at once.');
        }
        $text = $choice['message']['content'] ?? null;
        if (!is_string($text) || '' === $text) {
            throw new TranslationException('OpenAI did not answer with text.');
        }

        return $text;
    }
}
