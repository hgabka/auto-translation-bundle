<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Psr\Cache\InvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\Exception;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Event\AfterTranslateEvent;
use Hgabka\AutoTranslationBundle\Event\BeforeTranslateEvent;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Format;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\ObjectTranslatorInterface;
use Hgabka\AutoTranslationBundle\Translation\Segment;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(Translator::class)]
#[CoversClass(MappedObjectTranslator::class)]
#[CoversClass(ClientProvider::class)]
class TranslatorTest extends TestCase
{
    private FakeClient $client;

    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->client = new FakeClient();
        $this->dispatcher = new EventDispatcher();
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTranslatesTheMarkedPropertiesInPlace(): void
    {
        $article = new Article('Title', '<p>Body</p>');

        $result = $this->translator()->translate($article, 'en', 'hu');

        $this->assertSame('[en]Title', $article->title);
        $this->assertSame('[en]<p>Body</p>', $article->getBody());
        $this->assertSame('keep-me', $article->slug, 'only the marked properties are translated');
        $this->assertSame([2, 2, 0], [$result->segments, $result->translated, $result->skipped]);
        $this->assertSame('fake', $result->client);
        $this->assertSame(strlen('Title') + strlen('<p>Body</p>'), $result->characters);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTheObjectsWhoseTextsChangedAreReported(): void
    {
        $changed = new Article('Title', 'Body');
        $untouched = new Article('  ', null);
        $holder = new class($changed, $untouched) implements ObjectTranslatorInterface {
            public function __construct(private readonly object $changed, private readonly object $untouched)
            {
            }

            public function supports(object $object): bool
            {
                return self::class === $object::class;
            }

            public function extract(object $object): iterable
            {
                yield $this->changed;
                yield $this->untouched;
            }
        };

        $result = $this->translator([new MappedObjectTranslator(), $holder])->translate($holder, 'en');

        $this->assertSame([$changed], $result->objects, 'each object once, and only the ones with a translated text');
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testHtmlAndTextGoInSeparateRequests(): void
    {
        $this->translator()->translate(new Article('Title', '<b>x</b>'), 'en', 'hu');

        $formats = array_map(static fn (array $call): Format => $call[3], $this->client->calls);
        $this->assertEqualsCanonicalizing([Format::Text, Format::Html], $formats);
        $this->assertSame('hu', $this->client->calls[0][1]);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testPrivatePropertiesOfTheParentsAndTheChildAreFound(): void
    {
        $article = new SpecialArticle('Title', 'Body');

        $this->translator()->translate($article, 'de');

        $this->assertSame('[de]teaser', $article->getTeaser());
        $this->assertSame('[de]Title', $article->title);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTheSameTextIsSentOnce(): void
    {
        $first = new Article('Same', null);
        $second = new Article('Same', null);
        $holder = new class($first, $second) implements ObjectTranslatorInterface {
            public function __construct(private readonly object $first, private readonly object $second)
            {
            }

            public function supports(object $object): bool
            {
                return self::class === $object::class;
            }

            public function extract(object $object): iterable
            {
                yield $this->first;
                yield $this->second;
            }
        };

        $result = $this->translator([new MappedObjectTranslator(), $holder])->translate($holder, 'en');

        $this->assertSame('[en]Same', $first->title);
        $this->assertSame('[en]Same', $second->title);
        $this->assertSame([['Same']], array_map(static fn (array $call): array => $call[0], $this->client->calls));
        $this->assertSame(2, $result->translated);
        $this->assertSame(4, $result->characters);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testEmptyAndMissingValuesAreNotSent(): void
    {
        $this->translator()->translate(new Article('  ', null), 'en');

        $this->assertSame([], $this->client->calls);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testBlankAnswerLeavesTheTextAsItWas(): void
    {
        $this->client = new FakeClient('fake', blank: true);
        $article = new Article('Title', null);

        $result = $this->translator()->translate($article, 'en');

        $this->assertSame('Title', $article->title);
        $this->assertSame([1, 0, 1], [$result->segments, $result->translated, $result->skipped]);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testConfigurationMapsClassesThatCannotCarryTheAttribute(): void
    {
        $plain = new Plain();
        $translator = $this->translator([new MappedObjectTranslator([Plain::class => ['headline' => 'text', 'note' => 'html', 'missing' => 'text']])]);

        $translator->translate($plain, 'en');

        $this->assertSame('[en]Hello', $plain->headline);
        $this->assertSame('[en]Note', $plain->note);
        $this->assertSame('X1', $plain->code);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testConfigurationAppliesToSubclassesAndOverridesTheFormat(): void
    {
        $article = new Article('Title', '<p>x</p>');
        $translator = $this->translator([new MappedObjectTranslator([Article::class => ['body' => 'text']])]);

        $translator->translate($article, 'en');

        $this->assertCount(1, $this->client->calls, 'title and body are both text now: one request');
        $this->assertSame(Format::Text, $this->client->calls[0][3]);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testASeparateObjectTranslatorAddsToTheMappedOnes(): void
    {
        $article = new Article('Title', null);
        $extra = new class implements ObjectTranslatorInterface {
            public function supports(object $object): bool
            {
                return $object instanceof Article;
            }

            public function extract(object $object): iterable
            {
                if (!$object instanceof Article) {
                    return;
                }

                yield new Segment('extra', Format::Text, static function (string $translated) use ($object): void {
                    $object->slug = $translated;
                });
            }
        };

        $this->translator([new MappedObjectTranslator(), $extra])->translate($article, 'en');

        $this->assertSame('[en]Title', $article->title);
        $this->assertSame('[en]extra', $article->slug);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTheObjectsOfAMarkedCollectionAreTranslatedToo(): void
    {
        $first = new Entry('One');
        $second = new Entry('Two');
        $other = new Entry('Untouched');
        $timeline = new Timeline('Timeline', new \Doctrine\Common\Collections\ArrayCollection([$first, $second]), [$other]);

        $result = $this->translator()->translate($timeline, 'en');

        $this->assertSame('[en]Timeline', $timeline->heading);
        $this->assertSame('[en]One', $first->title);
        $this->assertSame('[en]Two', $second->title);
        $this->assertSame('keep', $first->code);
        $this->assertSame('Untouched', $other->title, 'a collection that is not marked is left alone');
        $this->assertSame(3, $result->translated);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testACollectionCanBeMarkedInTheConfigurationToo(): void
    {
        $entry = new Entry('One');
        $timeline = new Timeline('Timeline', [], [$entry]);
        $translator = $this->translator([new MappedObjectTranslator([Timeline::class => ['others' => 'collection']])]);

        $translator->translate($timeline, 'en');

        $this->assertSame('[en]One', $entry->title);
        $this->assertSame('[en]Timeline', $timeline->heading, 'the configuration adds to the attributes');
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testEmptyAndNonObjectCollectionItemsAreSkipped(): void
    {
        $timeline = new Timeline('T', [null, 'text', 5], null);

        $result = $this->translator()->translate($timeline, 'en');

        $this->assertSame(1, $result->translated);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testASharedEntryIsTranslatedOnce(): void
    {
        $shared = new Entry('Shared');
        $timeline = new Timeline(null, [$shared, $shared]);

        $result = $this->translator()->translate($timeline, 'en');

        $this->assertSame('[en]Shared', $shared->title);
        $this->assertSame(1, $result->segments);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testCyclesAreNotFollowedTwice(): void
    {
        $article = new Article('Title', null);
        $loop = new class($article) implements ObjectTranslatorInterface {
            public function __construct(private readonly object $article)
            {
            }

            public function supports(object $object): bool
            {
                return true;
            }

            public function extract(object $object): iterable
            {
                yield $this->article;
            }
        };

        $result = $this->translator([new MappedObjectTranslator(), $loop])->translate($article, 'en');

        $this->assertSame(1, $result->segments);
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testListenersCanRemoveSegmentsAndSeeTheResult(): void
    {
        $this->dispatcher->addListener(BeforeTranslateEvent::class, static function (BeforeTranslateEvent $event): void {
            $event->segments = array_values(array_filter($event->segments, static fn (Segment $segment): bool => 'Skip me' !== $segment->text));
        });
        $seen = null;
        $this->dispatcher->addListener(AfterTranslateEvent::class, static function (AfterTranslateEvent $event) use (&$seen): void {
            $seen = $event->result;
        });
        $article = new Article('Skip me', '<p>Body</p>');

        $this->translator()->translate($article, 'en');

        $this->assertSame('Skip me', $article->title);
        $this->assertSame('[en]<p>Body</p>', $article->getBody());
        $this->assertSame(1, $seen?->translated);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testNamedAndDefaultProviders(): void
    {
        $other = new FakeClient('other');
        $translator = $this->translator(clients: [$this->client, $other], default: 'fake');

        $translator->translate(new Article('a', null), 'en', null, 'other');
        $this->assertCount(1, $other->calls);
        $this->assertSame([], $this->client->calls);

        $translator->translate(new Article('a', null), 'en');
        $this->assertCount(1, $this->client->calls);
    }

    /**
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testSeveralProvidersWithoutADefaultNeedAChoice(): void
    {
        $translator = $this->translator(clients: [$this->client, new FakeClient('other')]);

        $this->expectException(ClientNotConfiguredException::class);
        $translator->translate(new Article('a', null), 'en');
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testOnlyTheProvidersWithAKeyAreOffered(): void
    {
        $provider = new ClientProvider([new FakeClient('deepl'), new FakeClient('claude', configured: false)]);

        $this->assertSame(['deepl'], array_keys($provider->all()));
        $this->assertSame(['deepl', 'claude'], array_keys($provider->registered()));
        $this->assertTrue($provider->has('deepl'));
        $this->assertFalse($provider->has('claude'));
        $this->assertTrue($provider->isRegistered('claude'));
    }

    /**
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testAProviderWithoutAKeyCannotBeUsed(): void
    {
        $translator = $this->translator(clients: [new FakeClient('deepl', configured: false)]);

        $this->expectException(ClientNotConfiguredException::class);
        $this->expectExceptionMessage('has no API key');
        $translator->translate(new Article('a', null), 'en', null, 'deepl');
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTheDefaultIsSkippedWhenItHasNoKeyAndTheOnlyUsableOneIsChosen(): void
    {
        $unusable = new FakeClient('deepl', configured: false);
        $usable = new FakeClient('claude');
        $translator = $this->translator(clients: [$unusable, $usable], default: 'deepl');

        $translator->translate(new Article('a', null), 'en');

        $this->assertSame([], $unusable->calls);
        $this->assertCount(1, $usable->calls);
    }

    /**
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testWithoutAnyUsableProviderThereIsNoDefault(): void
    {
        $translator = $this->translator(clients: [new FakeClient('deepl', configured: false)], default: 'deepl');

        $this->expectException(ClientNotConfiguredException::class);
        $translator->translate(new Article('a', null), 'en');
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testATextTranslatedBeforeComesFromTheMemory(): void
    {
        $translator = $this->translator(memory: new ArrayAdapter());

        $first = $translator->translate(new Article('Same', 'Other'), 'en', 'hu');
        $article = new Article('Same', 'Third');
        $second = $translator->translate($article, 'en', 'hu');

        $this->assertSame([0, 0], [$first->fromMemory, $second->fromMemory - 1], 'one text of the second round was remembered');
        $this->assertSame('[en]Same', $article->title);
        $this->assertCount(3, array_merge(...array_map(static fn (array $call): array => $call[0], $this->client->calls)), 'Same, Other, Third: each was sent once');
        $this->assertSame(strlen('Third'), $second->characters, 'only the new text is paid');
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTheMemoryIsPerProviderLanguageAndFormat(): void
    {
        $memory = new ArrayAdapter();
        $deepl = new FakeClient('deepl');
        $claude = new FakeClient('claude');
        $translator = $this->translator(clients: [$deepl, $claude], memory: $memory);

        $translator->translate(new Article('Same', null), 'en', 'hu', 'deepl');
        $translator->translate(new Article('Same', null), 'en', 'hu', 'claude');
        $translator->translate(new Article('Same', null), 'de', 'hu', 'deepl');
        $translator->translate(new Article('Same', null), 'en', 'hu', 'deepl');

        $this->assertCount(2, $deepl->calls, 'English once, German once; the repeated English one came from the memory');
        $this->assertCount(1, $claude->calls);
        $html = $translator->translateText('<b>Same</b>', 'en', 'hu', 'deepl', Format::Html);
        $this->assertSame('[en]<b>Same</b>', $html);
        $this->assertCount(3, $deepl->calls);
    }

    /**
     * @throws Exception
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testABlankAnswerIsNotRemembered(): void
    {
        $blank = new FakeClient('fake', blank: true);
        $memory = new ArrayAdapter();
        $translator = $this->translator(clients: [$blank], memory: $memory);

        $translator->translate(new Article('Same', null), 'en');
        $translator->translate(new Article('Same', null), 'en');

        $this->assertCount(2, $blank->calls, 'nothing worth remembering: asked again');
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testWithoutAMemoryEverythingIsSent(): void
    {
        $translator = $this->translator();

        $translator->translate(new Article('Same', null), 'en');
        $result = $translator->translate(new Article('Same', null), 'en');

        $this->assertCount(2, $this->client->calls);
        $this->assertSame(0, $result->fromMemory);
    }

    /**
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testUnknownProviderIsReported(): void
    {
        $this->expectException(ClientNotConfiguredException::class);
        $this->expectExceptionMessage('"nope"');

        $this->translator()->translate(new Article('a', null), 'en', null, 'nope');
    }

    /**
     * @throws ExpectationFailedException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function testTranslateTextReturnsTheTranslation(): void
    {
        $this->assertSame('[en]Szia', $this->translator()->translateText('Szia', 'en', 'hu'));
    }

    /**
     * @param null|list<ObjectTranslatorInterface> $objectTranslators
     * @param null|list<FakeClient>                $clients
     */
    private function translator(?array $objectTranslators = null, ?array $clients = null, ?string $default = null, ?CacheItemPoolInterface $memory = null): Translator
    {
        return new Translator(
            new ClientProvider($clients ?? [$this->client], $default),
            $objectTranslators ?? [new MappedObjectTranslator()],
            $this->dispatcher,
            $memory,
        );
    }
}
