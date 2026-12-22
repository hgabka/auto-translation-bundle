<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\UnknownClassOrInterfaceException;
use PHPUnit\Framework\ExpectationFailedException;
use RuntimeException;
use Symfony\Component\Console\Exception\LogicException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyPageCommand;
use Hgabka\AutoTranslationBundle\Integration\Node\PageTranslationApplier;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\AutoTranslationBundle\Translation\MappedObjectTranslator;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(CopyPageCommand::class)]
class CopyPageCommandTest extends TestCase
{
    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws RuntimeException
     * @throws UnknownClassOrInterfaceException
     * @throws LogicException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function testALanguageTheNodeDoesNotHaveGetsANewTranslation(): void
    {
        $node = $this->node(['hu']);
        $translations = $this->createMock(NodeTranslationRepository::class);
        $newTranslation = new NodeTranslation()->setLang('en')->setTitle('Cím')->setSlug('cim');
        $translations->expects($this->once())->method('createNodeTranslationFor')->with($this->isInstanceOf(PageWithParts::class), 'en', $node, 'auto-translation')->willReturn($newTranslation);
        $translations->expects($this->never())->method('addDraftNodeVersionFor');

        $tester = $this->runCommand($node, $translations, ['node' => 7, 'from' => 'hu', 'to' => 'en']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('New translation', $tester->getDisplay());
        $this->assertSame('[en]Cím', $newTranslation->getTitle());
        $this->assertSame('slug-[en]Cím', $newTranslation->getSlug());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws RuntimeException
     * @throws UnknownClassOrInterfaceException
     * @throws LogicException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function testAnExistingTranslationGetsANewDraftAndKeepsItsAddress(): void
    {
        $node = $this->node(['hu', 'en']);
        $translations = $this->createMock(NodeTranslationRepository::class);
        $existing = new NodeTranslation()->setLang('en')->setTitle('Old')->setSlug('old');
        $translations->expects($this->once())->method('addDraftNodeVersionFor')->with($this->isInstanceOf(PageWithParts::class), 'en', $node, 'auto-translation')->willReturn($existing);
        $translations->expects($this->never())->method('createNodeTranslationFor');

        $tester = $this->runCommand($node, $translations, ['node' => 7, 'from' => 'hu', 'to' => 'en']);

        $this->assertStringContainsString('New draft', $tester->getDisplay());
        $this->assertSame(['Old', 'old'], [$existing->getTitle(), $existing->getSlug()]);
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws RuntimeException
     * @throws LogicException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function testANodeWithoutThePageInTheSourceLanguageIsAnError(): void
    {
        $tester = $this->runCommand($this->node(['hu']), $this->createStub(NodeTranslationRepository::class), ['node' => 7, 'from' => 'de', 'to' => 'en']);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('has no public page in the language "de"', $tester->getDisplay());
    }

    /**
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws RuntimeException
     * @throws LogicException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    public function testAnUnknownProviderIsReported(): void
    {
        $tester = $this->runCommand($this->node(['hu']), $this->createStub(NodeTranslationRepository::class), ['node' => 7, 'from' => 'hu', 'to' => 'en', '--client' => 'nope']);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('"nope" is not configured', $tester->getDisplay());
    }

    /**
     * @param list<string> $languages
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function node(array $languages): Node
    {
        $node = new Node();
        foreach ($languages as $language) {
            $page = new PageWithParts();
            $page->setTitle('Cím');
            $version = $this->createStub(NodeVersion::class);
            $version->method('getRef')->willReturn($page);
            $translation = new NodeTranslation()->setLang($language)->setOnline(true);
            $translation->setPublicNodeVersion($version);
            $node->addNodeTranslation($translation);
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws NoPreviousThrowableException
     * @throws \Symfony\Component\Console\Exception\InvalidArgumentException
     */
    private function runCommand(Node $node, NodeTranslationRepository $translations, array $input): CommandTester
    {
        $nodes = $this->createStub(EntityRepository::class);
        $nodes->method('find')->willReturn($node);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class): object => Node::class === $class ? $nodes : $translations);

        $cloner = $this->createStub(CloneHelper::class);
        $cloner->method('deepCloneAndSave')->willReturnCallback(static function (PageWithParts $page): PageWithParts {
            $copy = new PageWithParts(9);
            $copy->setTitle($page->getTitle());

            return $copy;
        });
        $slugifier = $this->createStub(SlugifierInterface::class);
        $slugifier->method('slugify')->willReturnCallback(static fn (?string $text): string => 'slug-' . $text);
        $clients = new ClientProvider([new FakeClient()]);
        $translator = new Translator($clients, [new MappedObjectTranslator(['Hgabka\NodeBundle\Entity\AbstractPage' => ['title' => 'text']])], new EventDispatcher());

        $command = new Command('hgabka:auto-translation:copy-page');
        $command->setCode(new CopyPageCommand($em, $cloner, new PageTranslationApplier($translator, $em, $slugifier), $clients));
        $tester = new CommandTester($command);
        $tester->execute($input);

        return $tester;
    }
}
