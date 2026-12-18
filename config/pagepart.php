<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when the pagepart-bundle is installed
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()->autoconfigure()
        ->load('Hgabka\AutoTranslationBundle\Integration\PagePart\\', '../src/Integration/PagePart/')
    ;
};
