<?php

use Hgabka\AutoTranslationBundle\Integration\Media\LlmAltTextGenerator;
use Hgabka\MediaBundle\AltText\AltTextGeneratorInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// imported only when a media-bundle with alternative texts is installed
return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $services->set(LlmAltTextGenerator::class)->autowire();
    $services->alias(AltTextGeneratorInterface::class, LlmAltTextGenerator::class);
};
