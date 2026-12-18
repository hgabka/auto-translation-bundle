<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when the seo-bundle and the node-bundle are installed
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()->autoconfigure()
        ->load('Hgabka\AutoTranslationBundle\Integration\Seo\\', '../src/Integration/Seo/')
    ;
};
