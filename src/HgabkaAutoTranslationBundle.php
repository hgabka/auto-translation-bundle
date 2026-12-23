<?php

namespace Hgabka\AutoTranslationBundle;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Hgabka\AiBundle\Client\ClaudeClient;
use Hgabka\AiBundle\Client\OpenAiClient;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Client\GoogleClient;
use Hgabka\AutoTranslationBundle\Client\LlmTranslationClient;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use InvalidArgumentException;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use const ARRAY_FILTER_USE_KEY;

class HgabkaAutoTranslationBundle extends AbstractBundle
{
    /** the translation services: the name in the configuration => the class */
    private const array CLIENTS = [
        'deepl' => DeeplClient::class,
        'google' => GoogleClient::class,
    ];

    /** the language models of hgabka/ai-bundle; their keys belong to its configuration */
    private const array MODELS = [
        'claude' => ClaudeClient::class,
        'openai' => OpenAiClient::class,
    ];

    /** the texts of the classes of the other hgabka bundles; the "objects" configuration extends and overrides them */
    private const array DEFAULT_OBJECTS = [
        'Hgabka\\NodeBundle\\Entity\\AbstractPage' => ['title' => 'text', 'pageTitle' => 'text'],
        'Hgabka\\PagePartBundle\\Entity\\TextPagePart' => ['content' => 'html'],
        'Hgabka\\PagePartBundle\\Entity\\IntroTextPagePart' => ['content' => 'html'],
        'Hgabka\\PagePartBundle\\Entity\\HeaderPagePart' => ['title' => 'text'],
        'Hgabka\\PagePartBundle\\Entity\\ButtonPagePart' => ['linkText' => 'text'],
        'Hgabka\\PagePartBundle\\Entity\\LinkPagePart' => ['text' => 'text'],
        'Hgabka\\PagePartBundle\\Entity\\ImagePagePart' => ['caption' => 'text', 'altText' => 'text'],
        'Hgabka\\SeoBundle\\Entity\\Seo' => ['metaTitle' => 'text', 'metaDescription' => 'text', 'ogTitle' => 'text', 'ogDescription' => 'text', 'twitterTitle' => 'text', 'twitterDescription' => 'text'],
    ];

    protected string $extensionAlias = 'hgabka_auto_translation';

    /**
     * @return array<class-string, array<string, string>> the texts of the installed hgabka bundles
     */
    public static function defaultObjects(): array
    {
        return array_filter(self::DEFAULT_OBJECTS, class_exists(...), ARRAY_FILTER_USE_KEY);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        // the tables of the glossary are mapped only if the glossary integration is on (the parameter says so)
        if (class_exists(DoctrineOrmMappingsPass::class)) {
            $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
                ['Hgabka\\AutoTranslationBundle\\Integration\\Glossary\\Entity'],
                [__DIR__ . '/Integration/Glossary/Entity'],
                [],
                'hgabka_auto_translation.glossary_mapping',
            ));
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode()->children();

        $root->scalarNode('default_client')
            ->info('The provider used when nothing else is chosen (empty: the only configured one)')
            ->defaultNull()
        ;
        $root->arrayNode('memory')
            ->info('The translation memory: a text that was translated before (same provider, languages and format) is not sent and paid again')
            ->addDefaultsIfNotSet()
            ->children()
                ->booleanNode('enabled')->defaultTrue()->end()
                ->scalarNode('pool')->info('The cache pool that keeps the translations')->defaultValue('cache.app')->end()
                ->integerNode('lifetime')->info('Seconds')->min(60)->defaultValue(2592000)->end()
            ->end()
        ;
        $root->arrayNode('glossary')
            ->info('The glossary of the admin (needs Doctrine and SonataDoctrineORMAdminBundle, and the two tables of a migration)')
            ->addDefaultsIfNotSet()
            ->children()
                ->booleanNode('enabled')->defaultTrue()->end()
                ->scalarNode('name')->info('The name of the glossary at DeepL (if no "glossary_id" is given); give every environment sharing an account its own')->defaultValue(DeeplClient::DEFAULT_GLOSSARY_NAME)->cannotBeEmpty()->end()
                ->arrayNode('languages')->info('The languages of the admin form, e.g. [hu, en] (empty: the locales of the site from hgabka/utils-bundle, or the enabled locales of the framework)')->scalarPrototype()->end()->end()
            ->end()
        ;
        $root->booleanNode('async')
            ->info('"Copy and translate" only copies the page and sends a message (needs the Messenger): a worker translates it. Route TranslatePageMessage to a transport.')
            ->defaultFalse()
        ;
        $root->arrayNode('keep')
            ->info('Terms that must stay as they are (names, products): the language models are told so; DeepL has its glossary (glossary_id), Google has no such option')
            ->scalarPrototype()->end()
            ->defaultValue([])
        ;
        $root->arrayNode('objects')
            ->info('Translatable properties of classes that cannot carry the #[Translate] attribute: class => [property => text|html|collection]')
            ->useAttributeAsKey('class')
            ->arrayPrototype()
                ->useAttributeAsKey('property')
                ->enumPrototype()->values(['text', 'html', 'collection'])->end()
            ->end()
            ->defaultValue([])
        ;

        $clients = $root->arrayNode('clients')->addDefaultsIfNotSet()->children();

        $deepl = $clients->arrayNode('deepl')->children();
        $deepl->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $deepl->enumNode('formality')->values(['default', 'more', 'less', 'prefer_more', 'prefer_less']);
        $deepl->scalarNode('glossary_id')->info('The id of a glossary created at DeepL (it needs the source language)');
        $this->addCommon($deepl);

        $google = $clients->arrayNode('google')->children();
        $google->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $this->addCommon($google);

        foreach (array_keys(self::MODELS) as $name) {
            $model = $clients->arrayNode($name)
                ->info('Only what differs for the translation; the key is in hgabka_ai.clients (hgabka/ai-bundle)')
                ->validate()
                    ->ifTrue(static fn (array $options): bool => 'openai' === $name && isset($options['api_key']) && !isset($options['model']))
                    ->thenInvalid('A "model" is needed with the "api_key" of openai.')
                ->end()
                ->children()
            ;
            $model->scalarNode('api_key')
                ->cannotBeEmpty()
                ->setDeprecated('hgabka/auto-translation-bundle', '8.7', 'The "%path%" option is deprecated: give the key in "hgabka_ai.clients" (hgabka/ai-bundle).')
            ;
            $model->scalarNode('model')->info('Another model for the translation');
            $model->integerNode('max_tokens')->min(256);
            $model->scalarNode('instructions')->info('Extra rules for the translator model: tone, terms that stay as they are, ...');
            $this->addCommon($model);
        }
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws ParameterNotFoundException
     * @throws ServiceNotFoundException
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('hgabka_auto_translation.default_client', $config['default_client'])
            ->set('hgabka_auto_translation.async', $config['async'])

            ->set('hgabka_auto_translation.objects', array_replace(self::defaultObjects(), $config['objects']))
        ;

        $container->import('../config/services.php');
        // the integrations need Doctrine and the bundles they are made for (the extensions are not known here, the bundles are)
        $registered = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];
        $bundles = is_array($registered) ? $registered : [];
        $doctrine = isset($bundles['DoctrineBundle']);
        if ($doctrine && isset($bundles['HgabkaPagePartBundle'])) {
            $container->import('../config/pagepart.php');
        }
        if ($doctrine && isset($bundles['HgabkaNodeBundle'])) {
            $container->import('../config/node.php');
            if (isset($bundles['HgabkaSeoBundle'])) {
                $container->import('../config/seo.php');
            }
            if (class_exists(AsMessageHandler::class)) {
                $container->import('../config/messenger.php');
            }
        }

        if ($doctrine && $config['glossary']['enabled'] && isset($bundles['SonataAdminBundle'], $bundles['SonataDoctrineORMAdminBundle'])) {
            $container->parameters()
                ->set('hgabka_auto_translation.glossary_mapping', true)
                ->set('hgabka_auto_translation.glossary_languages', $config['glossary']['languages'])
            ;
            $container->import('../config/glossary.php');
        }

        // the translation memory is a cache pool of the application
        $translator = $container->services()->get(Translator::class);
        $translator->arg('$memory', $config['memory']['enabled'] ? service($config['memory']['pool']) : null);
        $translator->arg('$memoryLifetime', $config['memory']['lifetime']);

        // only the configured providers exist
        $services = $container->services();
        $common = ['keep' => $config['keep'], 'glossary_name' => $config['glossary']['name']];
        foreach (self::CLIENTS as $name => $class) {
            if (isset($config['clients'][$name])) {
                $services->set('hgabka_auto_translation.client.' . $name, $class)
                    ->args([
                        service('http_client'),
                        $config['clients'][$name] + $common,
                        service(GlossaryProviderInterface::class)->nullOnInvalid(),
                    ])
                    ->autoconfigure()
                ;
            }
        }

        // the language models of the ai-bundle translate with these options; a key given here (the old way) makes an own one
        $llm = ['*' => $common];
        foreach (self::MODELS as $name => $class) {
            $options = $config['clients'][$name] ?? null;
            if (null === $options) {
                continue;
            }
            $llm[$name] = $options + $common;
            if (isset($options['api_key'])) {
                $services->set('hgabka_auto_translation.client.' . $name, LlmTranslationClient::class)
                    ->args([
                        new Definition($class, [new Reference('http_client'), $options]),
                        service('http_client'),
                        $options + $common,
                        service(GlossaryProviderInterface::class)->nullOnInvalid(),
                    ])
                    ->autoconfigure()
                ;
            }
        }
        $container->parameters()->set('hgabka_auto_translation.llm', $llm);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function addCommon(NodeBuilder $client): void
    {
        $client->scalarNode('base_url')->info('Another address of the service (a proxy, a compatible service)');
        $client->floatNode('timeout')->min(1);
        $client->arrayNode('locale_map')
            ->info('Locale of the application => code of the provider (e.g. en: EN-US)')
            ->useAttributeAsKey('locale')
            ->scalarPrototype()->end()
        ;
    }
}
