<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Translation\TranslationResult;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Translates a copied page and saves it: the page, its page parts and SEO, and (for a new translation) the title and
 * the address of the node translation. The listener of the copy events, the command and the message handler use it.
 */
final readonly class PageTranslationApplier
{
    public function __construct(
        private Translator $translator,
        private EntityManagerInterface $em,
        #[Autowire(service: 'hgabka_utils.slugifier')]
        private SlugifierInterface $slugifier,
    ) {
    }

    /**
     * @param bool $newTranslation the translation of the node was just created from the page (the draft of an existing one keeps its address)
     *
     * @throws TranslationException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function apply(HasNodeInterface $page, NodeTranslation $nodeTranslation, ?string $from, string $client, bool $newTranslation): TranslationResult
    {
        $result = $this->translator->translate($page, (string) $nodeTranslation->getLang(), $from, $client);

        // a new translation got its address from the title of the original page
        $title = $page->getTitle();
        if ($newTranslation && null !== $title && '' !== trim($title)) {
            $nodeTranslation->setTitle($title);
            $nodeTranslation->setSlug($this->slugifier->slugify($title));
        }

        // an entity with explicit change tracking (the Seo) only gets its changes saved if it is persisted again
        foreach ([$page, ...$result->objects] as $translatedObject) {
            if ($this->em->contains($translatedObject)) {
                $this->em->persist($translatedObject);
            }
        }
        $this->em->flush();

        return $result;
    }
}
