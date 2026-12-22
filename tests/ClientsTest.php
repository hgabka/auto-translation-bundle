<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use JsonException;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\Exception;
use Hgabka\AutoTranslationBundle\Client\AbstractClient;
use Hgabka\AutoTranslationBundle\Client\ClaudeClient;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Client\GoogleClient;
use Hgabka\AutoTranslationBundle\Client\OpenAiClient;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use const JSON_THROW_ON_ERROR;

#[CoversClass(AbstractClient::class)]
#[CoversClass(DeeplClient::class)]
#[CoversClass(GoogleClient::class)]
#[CoversClass(ClaudeClient::class)]
#[CoversClass(OpenAiClient::class)]
class ClientsTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplSendsTheTextsAndTheHtmlFlag(): void
    {
        $client = new DeeplClient($this->http([['translations' => [['text' => 'Hello'], ['text' => 'World']]]]), ['api_key' => 'key:fx', 'formality' => 'more']);

        $this->assertSame(['Hello', 'World'], $client->translate(['Szia', 'Világ'], 'hu', 'en', Format::Html));

        $request = $this->requests[0];
        $this->assertSame('https://api-free.deepl.com/v2/translate', $request['url']);
        $this->assertContains('Authorization: DeepL-Auth-Key key:fx', $request['options']['headers']);
        $this->assertSame(
            ['text' => ['Szia', 'Világ'], 'target_lang' => 'EN-GB', 'source_lang' => 'HU', 'tag_handling' => 'html', 'formality' => 'more'],
            json_decode($request['options']['body'], true),
        );
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplPaidKeyAndLocaleMap(): void
    {
        $client = new DeeplClient($this->http([['translations' => [['text' => 'x']]]]), ['api_key' => 'paid', 'locale_map' => ['en' => 'EN-US']]);

        $client->translate(['a'], null, 'en');

        $this->assertSame('https://api.deepl.com/v2/translate', $this->requests[0]['url']);
        $body = json_decode($this->requests[0]['options']['body'], true);
        $this->assertSame('EN-US', $body['target_lang']);
        $this->assertArrayNotHasKey('source_lang', $body);
        $this->assertArrayNotHasKey('tag_handling', $body);
    }

    /**
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplCreatesAListsAndDeletesGlossaries(): void
    {
        $client = new DeeplClient($this->http([
            ['glossary_id' => 'abc-123'],
            ['glossaries' => [['glossary_id' => 'abc-123', 'name' => 'terms', 'dictionaries' => [['source_lang' => 'HU', 'target_lang' => 'EN', 'entry_count' => 2]]]]],
            [],
        ]), ['api_key' => 'key:fx']);

        $this->assertSame('abc-123', $client->createGlossary('terms', 'hu_HU', 'en_GB', ['portfólió' => 'portfolio', 'Symfony' => 'Symfony']));
        $this->assertSame([['id' => 'abc-123', 'name' => 'terms', 'from' => 'hu', 'to' => 'en', 'entries' => 2]], $client->listGlossaries());
        $client->deleteGlossary('abc-123');

        $this->assertSame('https://api-free.deepl.com/v3/glossaries', $this->requests[0]['url']);
        $this->assertSame(
            ['name' => 'terms', 'dictionaries' => [['source_lang' => 'hu', 'target_lang' => 'en', 'entries' => "portfólió\tportfolio\nSymfony\tSymfony", 'entries_format' => 'tsv']]],
            json_decode($this->requests[0]['options']['body'], true),
        );
        $this->assertSame(['GET', 'https://api-free.deepl.com/v3/glossaries'], [$this->requests[1]['method'], $this->requests[1]['url']]);
        $this->assertSame(['DELETE', 'https://api-free.deepl.com/v3/glossaries/abc-123'], [$this->requests[2]['method'], $this->requests[2]['url']]);
    }

    /**
     * @throws TranslationException
     */
    public function testAGlossaryNeedsEntries(): void
    {
        $this->expectException(TranslationException::class);

        new DeeplClient($this->http([]), ['api_key' => 'k'])->createGlossary('empty', 'hu', 'en', []);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplSplitsLongListsAndKeepsTheOrder(): void
    {
        $texts = array_map(static fn (int $i): string => 'text' . $i, range(1, 45));
        $responses = [
            ['translations' => array_map(static fn (int $i): array => ['text' => 'T' . $i], range(1, 40))],
            ['translations' => array_map(static fn (int $i): array => ['text' => 'T' . $i], range(41, 45))],
        ];

        $result = new DeeplClient($this->http($responses), ['api_key' => 'k'])->translate($texts, 'hu', 'de');

        $this->assertCount(2, $this->requests);
        $this->assertSame('T1', $result[0]);
        $this->assertSame('T45', $result[44]);
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testDeeplSupportedLanguages(): void
    {
        $client = new DeeplClient($this->http([]), ['api_key' => 'k']);

        $this->assertTrue($client->supportsLanguage('hu'));
        $this->assertTrue($client->supportsLanguage('en_GB'));
        $this->assertFalse($client->supportsLanguage('xx'));
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testGoogleDecodesTheEntitiesOfPlainText(): void
    {
        $client = new GoogleClient($this->http([['data' => ['translations' => [['translatedText' => 'It&#39;s &amp; fine']]]]]), ['api_key' => 'g']);

        $this->assertSame(["It's & fine"], $client->translate(['Rendben'], 'hu', 'en'));

        $request = $this->requests[0];
        $this->assertSame('https://translation.googleapis.com/language/translate/v2', $request['url']);
        $this->assertContains('X-goog-api-key: g', $request['options']['headers']);
        $this->assertSame(['q' => ['Rendben'], 'target' => 'en', 'format' => 'text', 'source' => 'hu'], json_decode($request['options']['body'], true));
    }

    /**
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testGoogleKeepsTheMarkupOfHtml(): void
    {
        $client = new GoogleClient($this->http([['data' => ['translations' => [['translatedText' => '<p>It&#39;s</p>']]]]]), ['api_key' => 'g']);

        $this->assertSame(['<p>It&#39;s</p>'], $client->translate(['<p>x</p>'], null, 'en_GB', Format::Html));
        $this->assertSame('html', json_decode($this->requests[0]['options']['body'], true)['format']);
        $this->assertSame('en', json_decode($this->requests[0]['options']['body'], true)['target']);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testClaudeRequestAndAnswer(): void
    {
        $answer = ['content' => [['type' => 'text', 'text' => '{"translations": ["Hello", "<b>World</b>"]}']], 'stop_reason' => 'end_turn'];
        $client = new ClaudeClient($this->http([$answer]), ['api_key' => 'sk', 'instructions' => 'Use a formal tone.']);

        $this->assertSame(['Hello', '<b>World</b>'], $client->translate(['Szia', '<b>Világ</b>'], 'hu', 'en', Format::Html));

        $request = $this->requests[0];
        $this->assertSame('https://api.anthropic.com/v1/messages', $request['url']);
        $this->assertContains('x-api-key: sk', $request['options']['headers']);
        $this->assertContains('anthropic-version: 2026-10-21', $request['options']['headers']);
        $body = json_decode($request['options']['body'], true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertSame(8192, $body['max_tokens']);
        foreach (['temperature', 'top_p', 'top_k'] as $rejected) {
            $this->assertArrayNotHasKey($rejected, $body, 'the API of 2026-10-21 rejects the sampling parameters');
        }
        $this->assertStringContainsString('exactly 2 strings', $body['system']);
        $this->assertStringContainsString('from the language "hu"', $body['system']);
        $this->assertStringContainsString('HTML', $body['system']);
        $this->assertStringContainsString('Use a formal tone.', $body['system']);
        $this->assertSame(['strings' => ['Szia', '<b>Világ</b>']], json_decode($body['messages'][0]['content'], true));
    }

    /**
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testTheTermsToKeepGoToTheLanguageModelsInThePrompt(): void
    {
        $answer = ['content' => [['type' => 'text', 'text' => '{"translations": ["Symfony app"]}']]];
        $client = new ClaudeClient($this->http([$answer]), ['api_key' => 'k', 'keep' => ['Symfony', 'Ibexa']]);

        $client->translate(['Symfony alkalmazás'], 'hu', 'en');

        $system = json_decode($this->requests[0]['options']['body'], true)['system'];
        $this->assertStringContainsString('Never translate these terms, keep them exactly as they are: "Symfony", "Ibexa".', $system);
    }

    /**
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testNoTermsNoSentenceInThePrompt(): void
    {
        $answer = ['choices' => [['message' => ['content' => '{"translations": ["a"]}'], 'finish_reason' => 'stop']]];
        $client = new OpenAiClient($this->http([$answer]), ['api_key' => 'k', 'model' => 'm', 'keep' => []]);

        $client->translate(['a'], null, 'en');

        $this->assertStringNotContainsString('Never translate', json_decode($this->requests[0]['options']['body'], true)['messages'][0]['content']);
    }

    /**
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplGetsTheGlossary(): void
    {
        $client = new DeeplClient($this->http([['translations' => [['text' => 'x']]]]), ['api_key' => 'k', 'glossary_id' => 'abc-123']);

        $client->translate(['a'], 'hu', 'en');

        $this->assertSame('abc-123', json_decode($this->requests[0]['options']['body'], true)['glossary_id']);
    }

    /**
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testClaudeAnswerInACodeBlockIsAccepted(): void
    {
        $answer = ['content' => [['type' => 'text', 'text' => "```json\n{\"translations\": [\"Hi\"]}\n```"]]];

        $this->assertSame(['Hi'], new ClaudeClient($this->http([$answer]), ['api_key' => 'k'])->translate(['Szia'], null, 'en'));
    }

    /**
     * @throws JsonException
     * @throws TranslationException
     */
    public function testClaudeWrongCountOrCutOffAnswerIsAnError(): void
    {
        $short = ['content' => [['type' => 'text', 'text' => '{"translations": ["one"]}']]];
        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('exactly 2');

        new ClaudeClient($this->http([$short]), ['api_key' => 'k'])->translate(['a', 'b'], null, 'en');
    }

    /**
     * @throws JsonException
     * @throws TranslationException
     */
    public function testClaudeCutOffAnswerIsAnError(): void
    {
        $cut = ['content' => [['type' => 'text', 'text' => '{"translations": ["o']], 'stop_reason' => 'max_tokens'];
        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('cut off');

        new ClaudeClient($this->http([$cut]), ['api_key' => 'k'])->translate(['a'], null, 'en');
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testOpenAiRequestAndAnswer(): void
    {
        $answer = ['choices' => [['message' => ['content' => '{"translations": ["Hallo"]}'], 'finish_reason' => 'stop']]];
        $client = new OpenAiClient($this->http([$answer]), ['api_key' => 'oa', 'model' => 'm1']);

        $this->assertSame(['Hallo'], $client->translate(['Hello'], 'en', 'de'));

        $request = $this->requests[0];
        $this->assertSame('https://api.openai.com/v1/chat/completions', $request['url']);
        $this->assertContains('Authorization: Bearer oa', $request['options']['headers']);
        $body = json_decode($request['options']['body'], true);
        $this->assertSame('m1', $body['model']);
        $this->assertSame(['type' => 'json_object'], $body['response_format']);
        $this->assertSame('system', $body['messages'][0]['role']);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testLlmSplitsBigListsByTheirSize(): void
    {
        $answers = [
            ['content' => [['type' => 'text', 'text' => json_encode(['translations' => ['A']])]]],
            ['content' => [['type' => 'text', 'text' => json_encode(['translations' => ['B']])]]],
        ];

        $result = new ClaudeClient($this->http($answers), ['api_key' => 'k'])->translate([str_repeat('a', 4000), str_repeat('b', 4000)], null, 'en');

        $this->assertSame(['A', 'B'], $result);
        $this->assertCount(2, $this->requests);
    }

    /**
     * @throws TranslationException
     */
    public function testServiceErrorsBecomeTranslationExceptions(): void
    {
        $client = new DeeplClient(new MockHttpClient(new MockResponse('{"message":"Quota exceeded"}', ['http_code' => 456])), ['api_key' => 'k']);

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('456: Quota exceeded');

        $client->translate(['a'], null, 'en');
    }

    /**
     * @throws TranslationException
     */
    public function testUnreachableServiceBecomesATranslationException(): void
    {
        $client = new GoogleClient(new MockHttpClient(new MockResponse('', ['error' => 'connection refused'])), ['api_key' => 'k']);

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('not reachable');

        $client->translate(['a'], null, 'en');
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAProviderIsConfiguredWithANonBlankKey(): void
    {
        $http = $this->http([]);

        $this->assertTrue(new DeeplClient($http, ['api_key' => 'k'])->isConfigured());
        foreach ([[], ['api_key' => ''], ['api_key' => '  ']] as $options) {
            $this->assertFalse(new DeeplClient($http, $options)->isConfigured());
            $this->assertFalse(new GoogleClient($http, $options)->isConfigured());
            $this->assertFalse(new ClaudeClient($http, $options)->isConfigured());
            $this->assertFalse(new OpenAiClient($http, $options + ['model' => 'm'])->isConfigured());
        }
    }

    /**
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testNothingIsRequestedForNoTexts(): void
    {
        $this->assertSame([], new DeeplClient($this->http([]), ['api_key' => 'k'])->translate([], null, 'en'));
        $this->assertSame([], $this->requests);
    }

    /**
     * @param list<array<string, mixed>> $answers JSON answers, one per request
     */
    private function http(array $answers): MockHttpClient
    {
        $queue = $answers;

        return new MockHttpClient(function (string $method, string $url, array $options) use (&$queue): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse(json_encode(array_shift($queue) ?? [], JSON_THROW_ON_ERROR));
        });
    }
}
