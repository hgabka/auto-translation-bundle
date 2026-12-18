<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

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
    public function testTheCopiedPageOfTheVersionIsTranslatedAndSaved(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $nodeTranslation = (new NodeTranslation())->setLang('en')->setTitle('Cím')->setSlug('cim');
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

    public function testTheDraftOfAnExistingTranslationKeepsItsAddress(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $nodeTranslation = (new NodeTranslation())->setLang('en')->setTitle('Old')->setSlug('old');
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn($page);
        $version->method('getNodeTranslation')->willReturn($nodeTranslation);

        $this->handler($this->entityManager($version))(new TranslatePageMessage(31, 'hu', 'fake', false));

        $this->assertSame('[en]Cím', $page->getTitle());
        $this->assertSame(['Old', 'old'], [$nodeTranslation->getTitle(), $nodeTranslation->getSlug()]);
    }

    public function testAPageDeletedMeanwhileIsSkipped(): void
    {
        $em = $this->mockedEntityManager(null);
        $em->expects($this->never())->method('flush');
        $client = new FakeClient();

        $this->handler($em, $client)(new TranslatePageMessage(31, 'hu', 'fake', true));

        $this->assertSame([], $client->calls);
    }

    private function mockedEntityManager(?NodeVersion $version): EntityManagerInterface&MockObject
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($version);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }

    private function entityManager(?NodeVersion $version): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($version);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }

    private function handler(EntityManagerInterface $em, ?FakeClient $client = null): TranslatePageHandler
    {
        $slugifier = $this->createStub(SlugifierInterface::class);
        $slugifier->method('slugify')->willReturnCallback(static fn (?string $text): string => 'slug-' . $text);
        $translator = new Translator(new ClientProvider([$client ?? new FakeClient()]), [new MappedObjectTranslator(['Hgabka\NodeBundle\Entity\AbstractPage' => ['title' => 'text']])], new EventDispatcher());

        return new TranslatePageHandler($em, new PageTranslationApplier($translator, $em, $slugifier));
    }
}
