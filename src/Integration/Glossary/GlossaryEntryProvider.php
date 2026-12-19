<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryLanguage;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Repository\GlossaryEntryRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The terms of the entries of the admin. A translation asks for them many times: they are read once.
 */
final class GlossaryEntryProvider implements GlossaryProviderInterface, ResetInterface
{
    /** @var array<string, array<string, string>> */
    private array $entries = [];

    public function __construct(private readonly GlossaryEntryRepository $repository)
    {
    }

    public function getEntries(?string $from, string $to): array
    {
        $from = null === $from ? null : GlossaryLanguage::code($from);
        $to = GlossaryLanguage::code($to);
        $key = $from . '>' . $to;

        if (!isset($this->entries[$key])) {
            $this->entries[$key] = [];

            try {
                foreach ($this->repository->findTerms($from, $to) as $term) {
                    $this->entries[$key][$term['source']] = $term['target'];
                }
            } catch (TableNotFoundException) {
                // the migration of the project is not run yet: the translations work without a glossary
            }
        }

        return $this->entries[$key];
    }

    public function reset(): void
    {
        $this->entries = [];
    }
}
