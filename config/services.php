<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// the services are described by attributes (#[AsCommand], #[AutoconfigureTag], #[Autowire], ...): the directory is loaded as it is
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()->autoconfigure()
        ->load('Hgabka\AutoTranslationBundle\\', '../src/')
        ->exclude('../src/{Attribute,Event,Exception,Glossary,Integration,Format.php,HgabkaAutoTranslationBundle.php,Client/*Client.php,Client/AbstractClient.php,Client/AbstractLlmClient.php,Translation/Segment.php,Translation/TranslationResult.php}')
    ;
};
