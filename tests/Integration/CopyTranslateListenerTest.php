<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\ExpectationFailedException;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\TranslationClientInterface;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;
use Hgabka\AutoTranslationBundle\Integration\Messenger\TranslatePageMessage;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslateListener;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslationProvider;
use Hgabka\AutoTranslationBundle\Integration\Node\PageTranslationApplier;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Event\CopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\RecopyPageTranslationNodeEvent;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(CopyTranslateListener::class)]
#[CoversClass(CopyTranslationProvider::class)]
class CopyTranslateListenerTest extends TestCase
{
    private Session $session;

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheCopyIsTranslatedAndTheNewTranslationGetsTheTranslatedAddress(): void
    {
        $event = $this->copyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        $this->listener($em, [new FakeClient()], ['translate' => 'fake'])->onCopy($event);

        $this->assertSame('[en]Cím', $event->getPage()->getTitle());
        $this->assertSame('[en]Cím', $event->getNodeTranslation()->getTitle());
        $this->assertSame('slug-[en]Cím', $event->getNodeTranslation()->getSlug());
        $this->assertSame(['success' => ['flash.translated']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheTranslatedEntitiesArePersistedAgainBeforeTheFlush(): void
    {
        $event = $this->copyEvent();
        $page = $event->getPage();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('contains')->willReturn(true);
        $em->expects($this->atLeastOnce())->method('persist')->with($page);
        $em->expects($this->once())->method('flush');

        $this->listener($em, [new FakeClient()], ['translate' => 'fake'])->onCopy($event);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testARecopyTranslatesTheDraftOnly(): void
    {
        $event = $this->recopyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        $this->listener($em, [new FakeClient()], ['translate' => 'fake'], post: true)->onRecopy($event);

        $this->assertSame('[en]Cím', $event->getPage()->getTitle());
        $this->assertSame('Régi cím', $event->getNodeTranslation()->getTitle());
        $this->assertSame('regi-cim', $event->getNodeTranslation()->getSlug());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testWithoutTheParameterNothingHappens(): void
    {
        $event = $this->copyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');
        $client = new FakeClient();

        $this->listener($em, [$client], [])->onCopy($event);

        $this->assertSame('Cím', $event->getPage()->getTitle());
        $this->assertSame([], $client->calls);
        $this->assertSame([], $this->session->getFlashBag()->all());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testUnknownProviderLeavesTheCopyAndWarns(): void
    {
        $event = $this->copyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->listener($em, [new FakeClient()], ['translate' => 'nope'])->onCopy($event);

        $this->assertSame('Cím', $event->getPage()->getTitle());
        $this->assertSame(['warning' => ['flash.unknown_client']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testAProviderWithoutAKeyLeavesTheCopyAndWarnsAboutIt(): void
    {
        $event = $this->copyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->listener($em, [new FakeClient('fake', configured: false)], ['translate' => 'fake'])->onCopy($event);

        $this->assertSame('Cím', $event->getPage()->getTitle());
        $this->assertSame(['warning' => ['flash.not_configured']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheDefaultProviderIsTheFirstOptionOfTheWindows(): void
    {
        $provider = new CopyTranslationProvider(new ClientProvider([new FakeClient('deepl'), new FakeClient('claude'), new FakeClient('openai')], 'claude'));

        $this->assertSame(['claude', 'deepl', 'openai'], array_keys($provider->getOptions()));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testWithoutADefaultTheOrderOfTheConfigurationStays(): void
    {
        $provider = new CopyTranslationProvider(new ClientProvider([new FakeClient('deepl'), new FakeClient('claude')]));

        $this->assertSame(['deepl', 'claude'], array_keys($provider->getOptions()));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheOptionsOfTheAdminAreOnlyTheUsableProviders(): void
    {
        $provider = new CopyTranslationProvider(new ClientProvider([new FakeClient('deepl'), new FakeClient('claude', configured: false)]));

        $this->assertSame(['deepl' => 'Deepl'], $provider->getOptions());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testAnUnsupportedLanguageLeavesTheCopyAndWarns(): void
    {
        $client = new class implements TranslationClientInterface {
            public function getName(): string
            {
                return 'fake';
            }

            public function getLabel(): string
            {
                return 'Fake';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function supportsLanguage(string $locale): bool
            {
                return 'en' !== $locale;
            }

            /**
             * @throws LogicException
             */
            public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
            {
                throw new LogicException('must not be called');
            }
        };
        $event = $this->copyEvent();

        $this->listener($this->createStub(EntityManagerInterface::class), [$client], ['translate' => 'fake'])->onCopy($event);

        $this->assertSame(['warning' => ['flash.unsupported_language']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testAFailingTranslationNeverFailsTheCopy(): void
    {
        $client = new class implements TranslationClientInterface {
            public function getName(): string
            {
                return 'fake';
            }

            public function getLabel(): string
            {
                return 'Fake';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function supportsLanguage(string $locale): bool
            {
                return true;
            }

            /**
             * @throws TranslationException
             */
            public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array
            {
                throw new TranslationException('quota exceeded');
            }
        };
        $event = $this->copyEvent();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->listener($em, [$client], ['translate' => 'fake'])->onCopy($event);

        $this->assertSame('Cím', $event->getPage()->getTitle());
        $this->assertSame(['error' => ['flash.failed']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheProvidersAreTheOptionsOfTheAdmin(): void
    {
        $provider = new CopyTranslationProvider(new ClientProvider([new FakeClient('deepl'), new FakeClient('claude')]));

        $this->assertSame(['deepl' => 'Deepl', 'claude' => 'Claude'], $provider->getOptions());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testWithTheQueueTheCopyOnlyGetsAMessage(): void
    {
        $event = $this->copyEvent();
        $event->getNodeVersion()->setId(31);
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->once())->method('dispatch')->with($this->callback(static fn (TranslatePageMessage $m): bool => 31 === $m->nodeVersionId && 'hu' === $m->from && 'fake' === $m->client && $m->newTranslation))->willReturn(new Envelope(new stdClass()));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');
        $client = new FakeClient();

        $this->listener($em, [$client], ['translate' => 'fake'], async: true, bus: $bus)->onCopy($event);

        $this->assertSame([], $client->calls, 'nothing is sent to the provider in the request');
        $this->assertSame('Cím', $event->getPage()->getTitle());
        $this->assertSame(['info' => ['flash.queued']], $this->session->getFlashBag()->all());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws \InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheQueueFlagWithoutABusTranslatesRightAway(): void
    {
        $event = $this->copyEvent();
        $em = $this->createStub(EntityManagerInterface::class);

        $this->listener($em, [new FakeClient()], ['translate' => 'fake'], async: true)->onCopy($event);

        $this->assertSame('[en]Cím', $event->getPage()->getTitle());
    }

    /**
     * @param list<TranslationClientInterface> $clients
     * @param array<string, string>            $parameters
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function listener(EntityManagerInterface $em, array $clients, array $parameters, bool $post = false, bool $async = false, ?MessageBusInterface $bus = null): CopyTranslateListener
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = $post ? new Request(request: $parameters) : new Request($parameters);
        $request->setSession($this->session);
        $requests = new RequestStack();
        $requests->push($request);

        $messages = $this->createStub(TranslatorInterface::class);
        $messages->method('trans')->willReturnArgument(0);
        $slugifier = $this->createStub(SlugifierInterface::class);
        $slugifier->method('slugify')->willReturnCallback(static fn (?string $text): string => 'slug-' . $text);

        $applier = new PageTranslationApplier(
            new Translator(new ClientProvider($clients), [new MappedObjectTranslator(['Hgabka\NodeBundle\Entity\AbstractPage' => ['title' => 'text']])], new EventDispatcher()),
            $em,
            $slugifier,
        );

        return new CopyTranslateListener($applier, new ClientProvider($clients), $requests, $messages, null, $async, $bus);
    }

    private function copyEvent(): CopyPageTranslationNodeEvent
    {
        return new CopyPageTranslationNodeEvent(...$this->eventArguments(false));
    }

    private function recopyEvent(): RecopyPageTranslationNodeEvent
    {
        return new RecopyPageTranslationNodeEvent(...$this->eventArguments(true));
    }

    /**
     * @return array{Node, NodeTranslation, NodeVersion, PageWithParts, NodeTranslation, NodeVersion, PageWithParts, string}
     */
    private function eventArguments(bool $recopy): array
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $original = new PageWithParts(8);
        $original->setTitle('Cím');

        $translation = new NodeTranslation()->setLang('en')->setTitle($recopy ? 'Régi cím' : 'Cím')->setSlug($recopy ? 'regi-cim' : 'cim');

        return [new Node(), $translation, new NodeVersion(), $page, new NodeTranslation()->setLang('hu'), new NodeVersion(), $original, 'hu'];
    }
}
