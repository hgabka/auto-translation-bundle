<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\AutoTranslationBundle\Client\ClaudeClient;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Client\OpenAiClient;
use Hgabka\AutoTranslationBundle\Integration\Media\LlmAltTextGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LlmAltTextGeneratorTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $sent = [];

    public function testClaudeGetsThePictureThoughDeeplIsTheDefault(): void
    {
        $http = $this->http(['content' => [['type' => 'text', 'text' => " Egy kutya a fűben.\n"]]]);
        $generator = new LlmAltTextGenerator(new ClientProvider([
            new DeeplClient($http, ['api_key' => 'd']),
            new ClaudeClient($http, ['api_key' => 'c']),
        ], 'deepl'));

        $this->assertTrue($generator->isAvailable());
        $this->assertSame('Egy kutya a fűben.', $generator->generate('PIC', 'image/png', 'hu', 'Buksi'));

        [$picture, $text] = $this->sent[0]['messages'][0]['content'];
        $this->assertSame(['type' => 'base64', 'media_type' => 'image/png', 'data' => base64_encode('PIC')], $picture['source']);
        $this->assertStringContainsString('Buksi', $text['text']);
        $this->assertStringContainsString('"hu"', $this->sent[0]['system']);
    }

    public function testOpenAiIsAskedForPlainText(): void
    {
        $http = $this->http(['choices' => [['message' => ['content' => 'A dog.']]]]);
        $generator = new LlmAltTextGenerator(new ClientProvider([new OpenAiClient($http, ['api_key' => 'o', 'model' => 'm'])]));

        $this->assertSame('A dog.', $generator->generate('PIC', 'image/png', 'en'));
        $this->assertArrayNotHasKey('response_format', $this->sent[0]);
        $this->assertSame('data:image/png;base64,' . base64_encode('PIC'), $this->sent[0]['messages'][1]['content'][1]['image_url']['url']);
    }

    public function testTheChosenClientIsUsedAndNotReplaced(): void
    {
        $http = $this->http(['choices' => [['message' => ['content' => 'A dog.']]]]);
        $clients = new ClientProvider([
            new DeeplClient($http, ['api_key' => 'd']),
            new ClaudeClient($http, ['api_key' => 'c']),
            new OpenAiClient($http, ['api_key' => 'o', 'model' => 'm']),
        ], 'deepl');

        $this->assertSame('A dog.', new LlmAltTextGenerator($clients, 'openai')->generate('PIC', 'image/png', 'en'));
        $this->assertSame('m', $this->sent[0]['model']);
        $this->assertFalse(new LlmAltTextGenerator($clients, 'deepl')->isAvailable());
        $this->assertFalse(new LlmAltTextGenerator($clients, 'unknown')->isAvailable());
    }

    public function testNotAvailableWithoutAKeyOrAModelWhichSees(): void
    {
        $http = $this->http([]);

        $this->assertFalse(new LlmAltTextGenerator(new ClientProvider([new DeeplClient($http, ['api_key' => 'd'])]))->isAvailable());
        $this->assertFalse(new LlmAltTextGenerator(new ClientProvider([new ClaudeClient($http, ['api_key' => ''])]))->isAvailable());
    }

    /**
     * @param array<string, mixed> $answer
     */
    private function http(array $answer): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $this->sent[] = json_decode((string) $options['body'], true);

            return new MockResponse((string) json_encode($answer));
        });
    }
}
