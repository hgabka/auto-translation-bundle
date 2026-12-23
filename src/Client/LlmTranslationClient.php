<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AiBundle\Client\AiClientInterface;
use Hgabka\AiBundle\Client\AiRequest;
use Hgabka\AiBundle\Exception\AiException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A language model of hgabka/ai-bundle as a translator. Options of the translation: model (another one than the
 * configured one of the client), instructions, keep, locale_map.
 */
final class LlmTranslationClient extends AbstractLlmClient
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly AiClientInterface $ai,
        HttpClientInterface $http,
        array $options = [],
        ?GlossaryProviderInterface $glossary = null,
    ) {
        parent::__construct($http, $options, $glossary);
    }

    public function getName(): string
    {
        return $this->ai->getName();
    }

    public function getLabel(): string
    {
        return $this->ai->getLabel();
    }

    public function isConfigured(): bool
    {
        return $this->ai->isConfigured();
    }

    protected function complete(string $system, string $user): string
    {
        try {
            return $this->ai->complete(new AiRequest($user, $system, json: true, model: $this->options['model'] ?? null));
        } catch (AiException $e) {
            throw new TranslationException($e->getMessage(), 0, $e);
        }
    }
}
