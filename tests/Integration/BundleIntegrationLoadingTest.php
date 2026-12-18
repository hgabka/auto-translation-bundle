<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\AutoTranslationBundle\HgabkaAutoTranslationBundle;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslateListener;
use Hgabka\AutoTranslationBundle\Integration\Node\CopyTranslationProvider;
use Hgabka\AutoTranslationBundle\Integration\PagePart\PagePartsTranslator;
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
     * @return iterable<string, array{list<string>, bool, bool}>
     */
    public static function bundles(): iterable
    {
        yield 'nothing else' => [[], false, false];
        yield 'no doctrine' => [['HgabkaNodeBundle', 'HgabkaPagePartBundle'], false, false];
        yield 'only the page parts' => [['DoctrineBundle', 'HgabkaPagePartBundle'], true, false];
        yield 'only the nodes' => [['DoctrineBundle', 'HgabkaNodeBundle'], false, true];
        yield 'both' => [['DoctrineBundle', 'HgabkaNodeBundle', 'HgabkaPagePartBundle'], true, true];
    }

    /**
     * @param list<string> $bundles
     */
    #[DataProvider('bundles')]
    public function testTheIntegrationsFollowTheRegisteredBundles(array $bundles, bool $pageParts, bool $nodes): void
    {
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.bundles' => array_fill_keys($bundles, 'Some\Bundle'),
        ]));

        (new HgabkaAutoTranslationBundle())->getContainerExtension()->load([[]], $container);

        $this->assertSame($pageParts, $container->hasDefinition(PagePartsTranslator::class));
        $this->assertSame($nodes, $container->hasDefinition(CopyTranslateListener::class));
        $this->assertSame($nodes, $container->hasDefinition(CopyTranslationProvider::class));
    }
}
