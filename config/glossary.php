<?php

use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Hgabka\AutoTranslationBundle\Integration\Glossary\GlossaryEntryProvider;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when Doctrine and the Sonata ORM admin are there
return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $services->defaults()->autowire()->autoconfigure();
    $services->load('Hgabka\AutoTranslationBundle\Integration\Glossary\\', '../src/Integration/Glossary/')
        ->exclude('../src/Integration/Glossary/{Entity,GlossarySyncResult.php}')
    ;
    $services->alias(GlossaryProviderInterface::class, GlossaryEntryProvider::class);
};
