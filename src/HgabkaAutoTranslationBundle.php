<?php

namespace Hgabka\AutoTranslationBundle;

use Hgabka\AutoTranslationBundle\Client\ClaudeClient;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Client\GoogleClient;
use Hgabka\AutoTranslationBundle\Client\OpenAiClient;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

class HgabkaAutoTranslationBundle extends AbstractBundle
{
    /** the built in providers: the name in the configuration => the class */
    private const array CLIENTS = [
        'deepl' => DeeplClient::class,
        'google' => GoogleClient::class,
        'claude' => ClaudeClient::class,
        'openai' => OpenAiClient::class,
    ];

    protected string $extensionAlias = 'hgabka_auto_translation';

    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode()->children();

        $root->scalarNode('default_client')
            ->info('The provider used when nothing else is chosen (empty: the only configured one)')
            ->defaultNull()
        ;
        $root->arrayNode('objects')
            ->info('Translatable properties of classes that cannot carry the #[Translate] attribute: class => [property => text|html]')
            ->useAttributeAsKey('class')
            ->arrayPrototype()
                ->useAttributeAsKey('property')
                ->enumPrototype()->values(['text', 'html'])->end()
            ->end()
            ->defaultValue([])
        ;

        $clients = $root->arrayNode('clients')->addDefaultsIfNotSet()->children();

        $deepl = $clients->arrayNode('deepl')->children();
        $deepl->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $deepl->enumNode('formality')->values(['default', 'more', 'less', 'prefer_more', 'prefer_less']);
        $this->addCommon($deepl);

        $google = $clients->arrayNode('google')->children();
        $google->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $this->addCommon($google);

        $claude = $clients->arrayNode('claude')->children();
        $claude->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $claude->scalarNode('model')->defaultValue('claude-haiku-5-5');
        $claude->integerNode('max_tokens')->min(256)->defaultValue(8192);
        $claude->scalarNode('instructions')->info('Extra rules for the translator model: tone, terms that stay as they are, ...');
        $this->addCommon($claude);

        $openai = $clients->arrayNode('openai')->children();
        $openai->scalarNode('api_key')->isRequired()->cannotBeEmpty();
        $openai->scalarNode('model')->isRequired()->cannotBeEmpty();
        $openai->scalarNode('instructions');
        $this->addCommon($openai);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('hgabka_auto_translation.default_client', $config['default_client'])
            ->set('hgabka_auto_translation.objects', $config['objects'])
        ;

        $container->import('../config/services.php');

        // only the configured providers exist
        $services = $container->services();
        foreach (self::CLIENTS as $name => $class) {
            if (isset($config['clients'][$name])) {
                $services->set('hgabka_auto_translation.client.' . $name, $class)
                    ->args([service('http_client'), $config['clients'][$name]])
                    ->autoconfigure()
                ;
            }
        }
    }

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
