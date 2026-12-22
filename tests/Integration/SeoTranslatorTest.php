<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\HgabkaAutoTranslationBundle;
use Hgabka\AutoTranslationBundle\Integration\Seo\SeoTranslator;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\PagePartBundle\Entity\TextPagePart;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Repository\SeoRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(SeoTranslator::class)]
class SeoTranslatorTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheSeoOfThePageIsTranslatedWithTheDefaultMapping(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $seo = new Seo()
            ->setMetaTitle('Meta cím')
            ->setMetaDescription('Meta leírás')
            ->setOgTitle('OG cím')
            ->setMetaAuthor('Harmat Gábor')
            ->setMetaRobots('noindex');

        $result = $this->translator($this->repository($seo))->translate($page, 'en', 'hu');

        $this->assertSame('[en]Meta cím', $seo->getMetaTitle());
        $this->assertSame('[en]Meta leírás', $seo->getMetaDescription());
        $this->assertSame('[en]OG cím', $seo->getOgTitle());
        $this->assertSame('Harmat Gábor', $seo->getMetaAuthor(), 'a name is not translated');
        $this->assertSame('noindex', $seo->getMetaRobots(), 'a technical value is not translated');
        $this->assertSame([$page, $seo], $result->objects, 'the translated entities are reported, to be saved');
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testAPageWithoutSeoIsFine(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');

        $result = $this->translator($this->repository(null))->translate($page, 'en', 'hu');

        $this->assertSame(1, $result->translated);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    public function testOnlyPagesAreLookedUp(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');
        $translator = new SeoTranslator($em);

        $this->assertTrue($translator->supports(new PageWithParts()));
        $this->assertFalse($translator->supports(new TextPagePart()));
        $this->assertSame([], iterator_to_array($translator->extract(new PageWithParts(null))), 'a page that is not saved has no seo');
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheDefaultMappingCoversTheSeoTexts(): void
    {
        $this->assertSame(
            ['metaTitle', 'metaDescription', 'ogTitle', 'ogDescription', 'twitterTitle', 'twitterDescription'],
            array_keys(HgabkaAutoTranslationBundle::defaultObjects()[Seo::class]),
        );
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function repository(?Seo $seo): SeoRepository
    {
        $repository = $this->createStub(SeoRepository::class);
        $repository->method('findFor')->willReturn($seo);

        return $repository;
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function translator(SeoRepository $repository): Translator
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return new Translator(
            new ClientProvider([new FakeClient()]),
            [new MappedObjectTranslator(HgabkaAutoTranslationBundle::defaultObjects()), new SeoTranslator($em)],
            new EventDispatcher(),
        );
    }
}
