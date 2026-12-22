<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The "copy and translate" of the admin for the console (e.g. for many pages at once): the page is copied from the
 * language of the node into the other one and translated. A language the node does not have yet gets a new
 * translation, one it has gets a new draft (nothing is published).
 */
#[AsCommand(name: 'hgabka:auto-translation:copy-page', description: 'Copies a page from one language into another and translates it (a new translation, or a new draft of an existing one)')]
final readonly class CopyPageCommand
{
    private const string OWNER = 'auto-translation';

    public function __construct(
        private EntityManagerInterface $em,
        private CloneHelper $cloneHelper,
        private PageTranslationApplier $applier,
        private ClientProvider $clients,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The id of the node')]
        int $node,
        #[Argument(description: 'The language to copy from, e.g. hu')]
        string $from,
        #[Argument(description: 'The language to copy into, e.g. en')]
        string $to,
        #[Option(description: 'Provider (empty: the default one)')]
        ?string $client = null,
    ): int {
        try {
            $provider = null === $client ? $this->clients->getDefault() : $this->clients->get($client);
        } catch (ClientNotConfiguredException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if (null === $provider) {
            $io->error('No translation provider is usable: name one with --client.');

            return Command::FAILURE;
        }

        $nodeEntity = $this->em->getRepository(Node::class)->find($node);
        $source = $nodeEntity?->getNodeTranslation($from, true);
        $page = $source?->getPublicNodeVersion()?->getRef($this->em);
        if (!$nodeEntity instanceof Node || !$page instanceof HasNodeInterface) {
            $io->error(sprintf('The node %d has no public page in the language "%s".', $node, $from));

            return Command::FAILURE;
        }

        /** @var NodeTranslationRepository $repository */
        $repository = $this->em->getRepository(NodeTranslation::class);
        $copy = $this->cloneHelper->deepCloneAndSave($page);
        if (!$copy instanceof HasNodeInterface) {
            $io->error('The copy of the page is not a page.');

            return Command::FAILURE;
        }

        // the owner of a version cannot be empty: no user in the console
        $new = null === $nodeEntity->getNodeTranslation($to, true);
        $nodeTranslation = $new
            ? $repository->createNodeTranslationFor($copy, $to, $nodeEntity, self::OWNER)
            : $repository->addDraftNodeVersionFor($copy, $to, $nodeEntity, self::OWNER);

        try {
            $result = $this->applier->apply($copy, $nodeTranslation, $from, $provider->getName(), $new);
        } catch (TranslationException $e) {
            $io->warning('The page was copied, but the translation failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%s of the node %d in "%s": %d texts translated with %s (%d characters sent, %d from the memory).',
            $new ? 'New translation' : 'New draft',
            $node,
            $to,
            $result->translated,
            $provider->getLabel(),
            $result->characters,
            $result->fromMemory,
        ));

        return Command::SUCCESS;
    }
}
