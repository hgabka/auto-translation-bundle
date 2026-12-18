<?php

namespace Hgabka\AutoTranslationBundle\Integration\Seo;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Translation\ObjectTranslatorInterface;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Repository\SeoRepository;

/**
 * The SEO data (meta and social titles and descriptions) of a page: it is an entity of its own, attached to the page,
 * and its texts come from the mapping of the Seo class (see the "objects" configuration).
 */
final readonly class SeoTranslator implements ObjectTranslatorInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function supports(object $object): bool
    {
        return $object instanceof HasNodeInterface;
    }

    public function extract(object $object): iterable
    {
        if (!$object instanceof HasNodeInterface || null === $object->getId()) {
            return;
        }

        /** @var SeoRepository $repository */
        $repository = $this->em->getRepository(Seo::class);
        $seo = $repository->findFor($object);
        if (null !== $seo) {
            yield $seo;
        }
    }
}
