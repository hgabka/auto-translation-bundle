<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\ExpectationFailedException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Integration\Messenger\TranslatePageHandler;
use Hgabka\AutoTranslationBundle\Integration\Messenger\TranslatePageMessage;
use Hgabka\AutoTranslationBundle\Integration\Node\PageTranslationApplier;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(TranslatePageHandler::class)]
#[CoversClass(PageTranslationApplier::class)]
class TranslatePageHandlerTest extends TestCase
{
    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws TranslationException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheCopiedPageOfTheVersionIsTranslatedAndSaved(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $nodeTranslation = new NodeTranslation()->setLang('en')->setTitle('Cím')->setSlug('cim');
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn($page);
        $version->method('getNodeTranslation')->willReturn($nodeTranslation);
        $em = $this->mockedEntityManager($version);
        $em->expects($this->once())->method('flush');
        $em->method('contains')->willReturn(true);
        $em->expects($this->atLeastOnce())->method('persist')->with($page);

        $this->handler($em)(new TranslatePageMessage(31, 'hu', 'fake', true));

        $this->assertSame('[en]Cím', $page->getTitle());
        $this->assertSame('[en]Cím', $nodeTranslation->getTitle(), 'a new translation gets the translated title');
        $this->assertSame('slug-[en]Cím', $nodeTranslation->getSlug());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws TranslationException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheDraftOfAnExistingTranslationKeepsItsAddress(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $nodeTranslation = new NodeTranslation()->setLang('en')->setTitle('Old')->setSlug('old');
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn($page);
        $version->method('getNodeTranslation')->willReturn($nodeTranslation);

        $this->handler($this->entityManager($version))(new TranslatePageMessage(31, 'hu', 'fake', false));

        $this->assertSame('[en]Cím', $page->getTitle());
        $this->assertSame(['Old', 'old'], [$nodeTranslation->getTitle(), $nodeTranslation->getSlug()]);
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws TranslationException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testAPageDeletedMeanwhileIsSkipped(): void
    {
        $em = $this->mockedEntityManager(null);
        $em->expects($this->never())->method('flush');
        $client = new FakeClient();

        $this->handler($em, $client)(new TranslatePageMessage(31, 'hu', 'fake', true));

        $this->assertSame([], $client->calls);
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function mockedEntityManager(?NodeVersion $version): EntityManagerInterface&MockObject
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($version);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function entityManager(?NodeVersion $version): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($version);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function handler(EntityManagerInterface $em, ?FakeClient $client = null): TranslatePageHandler
    {
        $slugifier = $this->createStub(SlugifierInterface::class);
        $slugifier->method('slugify')->willReturnCallback(static fn (?string $text): string => 'slug-' . $text);
        $translator = new Translator(new ClientProvider([$client ?? new FakeClient()]), [new MappedObjectTranslator(['Hgabka\NodeBundle\Entity\AbstractPage' => ['title' => 'text']])], new EventDispatcher());

        return new TranslatePageHandler($em, new PageTranslationApplier($translator, $em, $slugifier));
    }
}
