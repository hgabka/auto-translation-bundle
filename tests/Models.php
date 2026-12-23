<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AiBundle\Client\ClaudeClient;
use Hgabka\AiBundle\Client\OpenAiClient;
use Hgabka\AutoTranslationBundle\Client\LlmTranslationClient;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The translators made of the two built in language models. */
trait Models
{
    /**
     * @param array<string, mixed> $options
     */
    private function claude(HttpClientInterface $http, array $options, ?GlossaryProviderInterface $glossary = null): LlmTranslationClient
    {
        return new LlmTranslationClient(new ClaudeClient($http, $options), $http, $options, $glossary);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function openai(HttpClientInterface $http, array $options): LlmTranslationClient
    {
        return new LlmTranslationClient(new OpenAiClient($http, $options), $http, $options);
    }
}
