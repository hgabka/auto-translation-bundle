<?php

namespace Hgabka\AutoTranslationBundle\Tests\Glossary;

use Psr\Cache\InvalidArgumentException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Tests\Models;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\Exception;
use JsonException;
use ReflectionException;
use Hgabka\AutoTranslationBundle\Client\LlmTranslationClient;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryFile;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Tests\ScriptedHttpClient;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use const JSON_THROW_ON_ERROR;

#[CoversClass(DeeplClient::class)]
#[CoversClass(LlmTranslationClient::class)]
#[CoversClass(Translator::class)]
#[CoversClass(GlossaryFile::class)]
class GlossaryUseTest extends TestCase
{
    use Models;

    /** @var list<array{url: string, body: array<string, mixed>}> */
    private array $requests = [];

    /**
     * @throws ExpectationFailedException
     * @throws TranslationException
     */
    public function testDeeplSendsTheGlossaryOfTheLanguagePair(): void
    {
        $client = new DeeplClient($this->http([
            ['translations' => [['text' => 'x']]],
        ], $this->glossaries()), ['api_key' => 'k'], new FixedGlossary(['kutya' => 'hound']));

        $client->translate(['kutya'], 'hu_HU', 'en_GB');

        $this->assertSame('g1', $this->requests[1]['body']['glossary_id']);
    }

    /**
     * @throws Exception
     * @throws TranslationException
     */
    public function testDeeplLeavesOutAGlossaryWithoutADictionaryForThePair(): void
    {
        $client = new DeeplClient($this->http([['translations' => [['text' => 'x']]]], $this->glossaries()), ['api_key' => 'k'], new FixedGlossary(['kutya' => 'Hund']));

        $client->translate(['kutya'], 'hu', 'de');

        $this->assertArrayNotHasKey('glossary_id', $this->requests[1]['body']);
    }

    /**
     * @throws Exception
     * @throws TranslationException
     */
    public function testDeeplAsksForNoGlossaryWithoutTermsOrSourceLanguage(): void
    {
        $glossary = new FixedGlossary();
        $client = new DeeplClient($this->http([['translations' => [['text' => 'x']]], ['translations' => [['text' => 'x']]]]), ['api_key' => 'k'], $glossary);

        $client->translate(['a'], 'hu', 'en');
        $glossary->entries = ['a' => 'b'];
        $client->translate(['a'], null, 'en');

        $this->assertCount(2, $this->requests);
    }

    /**
     * @throws ExpectationFailedException
     * @throws JsonException
     * @throws TranslationException
     */
    public function testAModelGetsOnlyTheFoundTermsOfALargeGlossary(): void
    {
        $entries = ['Kutya' => 'hound', 'macska' => 'feline'];
        for ($i = 0; $i < 100; ++$i) {
            $entries['term' . $i . 'x'] = 'y';
        }
        $client = $this->claude($this->http([['content' => [['type' => 'text', 'text' => '{"translations": ["x"]}']]]]), ['api_key' => 'k'], new FixedGlossary($entries));

        $client->translate(['A kutya'], 'hu', 'en');

        $prompt = json_encode($this->requests[0]['body'], JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('hound', $prompt);
        $this->assertStringNotContainsString('feline', $prompt);
    }

    /**
     * @throws Exception
     * @throws ReflectionException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testAChangedGlossaryIsNotAnsweredFromTheMemory(): void
    {
        $glossary = new FixedGlossary();
        $translator = new Translator(new ClientProvider([new FakeClient()]), [], new EventDispatcher(), new ArrayAdapter(), 60, $glossary);
        $translate = static fn (): string => $translator->translateText('Szia', 'en', 'hu', 'fake');

        $translate();
        $cache = new \ReflectionProperty($translator, 'memory')->getValue($translator);
        $this->assertInstanceOf(ArrayAdapter::class, $cache);
        $this->assertCount(1, $cache->getValues());

        $glossary->entries = ['Szia' => 'Hiya'];
        $translate();

        $this->assertCount(2, $cache->getValues());
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheFileOfAGlossary(): void
    {
        $this->assertSame(
            ['kutya' => 'dog', 'alma' => 'apple, red'],
            GlossaryFile::parse("\xEF\xBB\xBFkutya\tdog\r\nalma,\"apple, red\"\nüres,\n\n"),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function glossaries(): array
    {
        return ['glossaries' => [['glossary_id' => 'g1', 'name' => 'hgabka-website', 'dictionaries' => [['source_lang' => 'HU', 'target_lang' => 'EN']]]]];
    }

    /**
     * @param list<array<string, mixed>> $answers
     * @param null|array<string, mixed>  $glossaries the answer of the list of the glossaries, asked before the translation
     */
    private function http(array $answers, ?array $glossaries = null): MockHttpClient
    {
        if (null !== $glossaries) {
            array_unshift($answers, $glossaries);
        }

        return new MockHttpClient(function (string $method, string $url, array $options) use (&$answers): MockResponse {
            /** @var array<string, mixed> $body */
            $body = isset($options['body']) && is_string($options['body']) ? json_decode($options['body'], true) : [];
            $this->requests[] = ['url' => $url, 'body' => $body];

            return new MockResponse(json_encode(array_shift($answers), JSON_THROW_ON_ERROR));
        });
    }
}
