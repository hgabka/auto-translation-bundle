<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use JsonException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use const JSON_THROW_ON_ERROR;

/** A HTTP client that answers with the given JSON bodies, one per request (it can be given to a service definition). */
final class ScriptedHttpClient extends MockHttpClient
{
    /**
     * @param list<array<string, mixed>> $answers
     *
     * @throws JsonException
     */
    public function __construct(array $answers)
    {
        parent::__construct(array_map(static fn (array $answer): MockResponse => new MockResponse(json_encode($answer, JSON_THROW_ON_ERROR)), $answers));
    }
}
