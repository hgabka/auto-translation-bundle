<?php

namespace Hgabka\AutoTranslationBundle\Integration\PagePart;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Translation\ObjectTranslatorInterface;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;
use Hgabka\PagePartBundle\Repository\PagePartRefRepository;
use Hgabka\UtilsBundle\Helper\ClassLookup;

/**
 * The page parts of a page (in every context of it): they are translated as objects of their own, so the texts of
 * a page part come from the attributes and the "objects" configuration of its class.
 */
final readonly class PagePartsTranslator implements ObjectTranslatorInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function supports(object $object): bool
    {
        return $object instanceof HasPagePartsInterface;
    }

    public function extract(object $object): iterable
    {
        if (!$object instanceof HasPagePartsInterface || null === $object->getId()) {
            return;
        }

        /** @var PagePartRefRepository $repository */
        $repository = $this->em->getRepository(PagePartRef::class);
        $contexts = [];
        foreach ($repository->findBy(['pageId' => $object->getId(), 'pageEntityname' => ClassLookup::getClass($object)]) as $ref) {
            $contexts[(string) $ref->getContext()] = true;
        }

        foreach (array_keys($contexts) as $context) {
            yield from $repository->getPageParts($object, (string) $context);
        }
    }
}
