<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when the node-bundle is installed
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()->autoconfigure()
        ->load('Hgabka\AutoTranslationBundle\Integration\Node\\', '../src/Integration/Node/')
    ;
};
