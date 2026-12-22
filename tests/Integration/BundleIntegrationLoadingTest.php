<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\ExpectationFailedException;
use Hgabka\AutoTranslationBundle\HgabkaAutoTranslationBundle;
use Hgabka\AutoTranslationBundle\Integration\Messenger\TranslatePageHandler;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyPageCommand;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslateListener;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslationProvider;
use Hgabka\AutoTranslationBundle\Integration\Node\PageTranslationApplier;
use Hgabka\AutoTranslationBundle\Integration\Node\RetranslateMenuListener;
use Hgabka\AutoTranslationBundle\Integration\PagePart\PagePartsTranslator;
use Hgabka\AutoTranslationBundle\Integration\Seo\SeoTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * The integrations are loaded by the registered bundles ("kernel.bundles"), not by the classes that happen to exist.
 */
#[CoversClass(HgabkaAutoTranslationBundle::class)]
class BundleIntegrationLoadingTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, bool, bool, bool}>
     */
    public static function bundles(): iterable
    {
        yield 'nothing else' => [[], false, false, false];
        yield 'no doctrine' => [['HgabkaNodeBundle', 'HgabkaPagePartBundle', 'HgabkaSeoBundle'], false, false, false];
        yield 'only the page parts' => [['DoctrineBundle', 'HgabkaPagePartBundle'], true, false, false];
        yield 'only the nodes' => [['DoctrineBundle', 'HgabkaNodeBundle'], false, true, false];
        yield 'the seo needs the nodes' => [['DoctrineBundle', 'HgabkaSeoBundle'], false, false, false];
        yield 'nodes and seo' => [['DoctrineBundle', 'HgabkaNodeBundle', 'HgabkaSeoBundle'], false, true, true];
        yield 'everything' => [['DoctrineBundle', 'HgabkaNodeBundle', 'HgabkaPagePartBundle', 'HgabkaSeoBundle'], true, true, true];
    }

    /**
     * @param list<string> $bundles
     *
     * @throws ExpectationFailedException
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    #[DataProvider('bundles')]
    public function testTheIntegrationsFollowTheRegisteredBundles(array $bundles, bool $pageParts, bool $nodes, bool $seo): void
    {
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.bundles' => array_fill_keys($bundles, 'Some\Bundle'),
        ]));

        new HgabkaAutoTranslationBundle()->getContainerExtension()->load([[]], $container);

        $this->assertSame($pageParts, $container->hasDefinition(PagePartsTranslator::class));
        $this->assertSame($nodes, $container->hasDefinition(CopyTranslateListener::class));
        $this->assertSame($nodes, $container->hasDefinition(CopyTranslationProvider::class));
        $this->assertSame($nodes, $container->hasDefinition(PageTranslationApplier::class));
        $this->assertSame($nodes, $container->hasDefinition(CopyPageCommand::class));
        $this->assertSame($nodes, $container->hasDefinition(RetranslateMenuListener::class));
        // the Messenger is installed here: its handler comes with the node integration
        $this->assertSame($nodes, $container->hasDefinition(TranslatePageHandler::class));
        $this->assertSame($seo, $container->hasDefinition(SeoTranslator::class));
    }
}
