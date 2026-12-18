<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use Hgabka\NodeBundle\Entity\AbstractPage;
use Hgabka\NodeBundle\Helper\RenderContext;
use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;

class PageWithParts extends AbstractPage implements HasPagePartsInterface
{
    public function __construct(?int $id = 7)
    {
        $this->setId($id);
    }

    public function getPagePartAdminConfigurations(): array
    {
        return [];
    }

    public function getDefaultAdminType(): string
    {
        return 'App\\Form\\PageType';
    }

    public function getPossibleChildTypes(): array
    {
        return [];
    }

    public function isStructureNode(): bool
    {
        return false;
    }

    public function service(ServiceLocator $container, Request $request, RenderContext $context): void
    {
    }
}
