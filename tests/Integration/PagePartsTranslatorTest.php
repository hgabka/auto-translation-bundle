<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\ExpectationFailedException;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\HgabkaAutoTranslationBundle;
use Hgabka\AutoTranslationBundle\Integration\PagePart\PagePartsTranslator;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\PagePartBundle\Entity\HeaderPagePart;
use Hgabka\PagePartBundle\Entity\ImagePagePart;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\PagePartBundle\Entity\TextPagePart;
use Hgabka\PagePartBundle\Repository\PagePartRefRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(PagePartsTranslator::class)]
#[CoversClass(HgabkaAutoTranslationBundle::class)]
class PagePartsTranslatorTest extends TestCase
{
    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testThePageAndItsPagePartsOfEveryContextAreTranslatedWithTheDefaultMapping(): void
    {
        $page = new PageWithParts();
        $page->setTitle('Cím');
        $text = new TextPagePart()->setContent('<p>Szöveg</p>');
        $header = new HeaderPagePart()->setTitle('Fejléc');
        $image = new ImagePagePart()->setCaption('Felirat')->setAltText('Leírás');

        $repository = $this->createMock(PagePartRefRepository::class);
        $repository->method('findBy')->willReturn([$this->ref('main'), $this->ref('main'), $this->ref('sidebar')]);
        $repository->expects($this->exactly(2))->method('getPageParts')->willReturnCallback(
            static fn (object $page, string $context): array => 'main' === $context ? [$text, $header] : [$image],
        );
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $client = new FakeClient();
        $translator = new Translator(
            new ClientProvider([$client]),
            [new MappedObjectTranslator(HgabkaAutoTranslationBundle::defaultObjects()), new PagePartsTranslator($em)],
            new EventDispatcher(),
        );

        $result = $translator->translate($page, 'en', 'hu');

        $this->assertSame('[en]Cím', $page->getTitle());
        $this->assertSame('[en]<p>Szöveg</p>', $text->getContent());
        $this->assertSame('[en]Fejléc', $header->getTitle());
        $this->assertSame('[en]Felirat', $image->getCaption());
        $this->assertSame('[en]Leírás', $image->getAltText());
        $this->assertSame(5, $result->translated);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    public function testAPageThatIsNotSavedYetHasNoPageParts(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');

        $this->assertSame([], iterator_to_array(new PagePartsTranslator($em)->extract(new PageWithParts(null))));
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    public function testOnlyPagesWithPagePartsAreSupported(): void
    {
        $translator = new PagePartsTranslator($this->createStub(EntityManagerInterface::class));

        $this->assertTrue($translator->supports(new PageWithParts()));
        $this->assertFalse($translator->supports(new TextPagePart()));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testTheDefaultMappingCoversTheInstalledPagePartsOfTheBundle(): void
    {
        $defaults = HgabkaAutoTranslationBundle::defaultObjects();

        $this->assertSame(['content' => 'html'], $defaults[TextPagePart::class]);
        $this->assertSame(['title' => 'text', 'pageTitle' => 'text'], $defaults['Hgabka\NodeBundle\Entity\AbstractPage']);
    }

    private function ref(string $context): PagePartRef
    {
        return new PagePartRef()->setContext($context);
    }
}
