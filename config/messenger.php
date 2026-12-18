<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when the node integration and the Messenger are there
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()->autoconfigure()
        ->load('Hgabka\AutoTranslationBundle\Integration\Messenger\\', '../src/Integration/Messenger/')
        ->exclude('../src/Integration/Messenger/TranslatePageMessage.php')
    ;
};
