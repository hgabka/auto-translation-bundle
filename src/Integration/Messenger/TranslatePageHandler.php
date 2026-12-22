<?php

namespace Hgabka\AutoTranslationBundle\Integration\Messenger;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Integration\Node\PageTranslationApplier;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * A failing provider throws: the retry strategy of the transport decides what happens (retries, failure transport).
 */
#[AsMessageHandler]
final readonly class TranslatePageHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private PageTranslationApplier $applier,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @throws TranslationException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function __invoke(TranslatePageMessage $message): void
    {
        $version = $this->em->getRepository(NodeVersion::class)->find($message->nodeVersionId);
        $page = $version?->getRef($this->em);
        $nodeTranslation = $version?->getNodeTranslation();
        if (null === $page || null === $nodeTranslation) {
            // the page was deleted while the message waited
            $this->logger?->warning('The page to translate does not exist any more.', ['nodeVersion' => $message->nodeVersionId]);

            return;
        }

        $result = $this->applier->apply($page, $nodeTranslation, $message->from, $message->client, $message->newTranslation);
        $this->logger?->info('The copied page was translated.', ['nodeVersion' => $message->nodeVersionId, 'client' => $message->client, 'texts' => $result->translated, 'characters' => $result->characters]);
    }
}
