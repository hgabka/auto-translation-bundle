<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

abstract class AbstractClient implements TranslationClientInterface
{
    /**
     * @param array<string, mixed> $options the configuration of the provider
     */
    public function __construct(
        protected readonly HttpClientInterface $http,
        protected readonly array $options = [],
        protected readonly ?GlossaryProviderInterface $glossary = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim((string) ($this->options['api_key'] ?? ''));
    }

    public function supportsLanguage(string $locale): bool
    {
        return true;
    }

    /**
     * The code of the provider for a locale of the application: the "locale_map" of the configuration first,
     * then the language without the region.
     */
    protected function languageCode(string $locale): string
    {
        $map = $this->options['locale_map'] ?? [];
        if (isset($map[$locale])) {
            return (string) $map[$locale];
        }

        $language = strtolower(str_replace('_', '-', $locale));
        if (isset($map[$language])) {
            return (string) $map[$language];
        }

        return explode('-', $language)[0];
    }

    /**
     * @param list<string> $texts
     *
     * @return list<array<int, string>> the texts of the requests, keyed by their position in $texts
     */
    protected function chunk(array $texts, int $maxItems, int $maxCharacters): array
    {
        $chunks = [];
        $current = [];
        $size = 0;
        foreach ($texts as $index => $text) {
            $length = mb_strlen($text);
            if ([] !== $current && (count($current) >= $maxItems || $size + $length > $maxCharacters)) {
                $chunks[] = $current;
                $current = [];
                $size = 0;
            }
            $current[$index] = $text;
            $size += $length;
        }
        if ([] !== $current) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws TranslationException
     *
     * @return array<string, mixed>
     */
    protected function requestJson(string $method, string $url, array $options): array
    {
        try {
            $response = $this->http->request($method, $url, $options + ['timeout' => (float) ($this->options['timeout'] ?? 30)]);

            return $this->decode($response);
        } catch (ExceptionInterface $e) {
            throw new TranslationException(sprintf('The "%s" translation service is not reachable: %s', $this->getName(), $e->getMessage()), 0, $e);
        }
    }

    /**
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TranslationException
     * @throws TransportExceptionInterface
     *
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $body = $response->getContent(false);
        $data = json_decode($body, true);

        if ($status >= 400) {
            $message = is_array($data) ? ($data['message'] ?? $data['error']['message'] ?? $data['error'] ?? null) : null;

            throw new TranslationException(sprintf('The "%s" translation service answered with %d: %s', $this->getName(), $status, is_string($message) ? $message : substr($body, 0, 200)));
        }

        if ('' === trim($body)) {
            // e.g. 204 to a DELETE
            return [];
        }

        if (!is_array($data)) {
            throw new TranslationException(sprintf('The "%s" translation service did not answer with JSON.', $this->getName()));
        }

        return $data;
    }
}
