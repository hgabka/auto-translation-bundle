<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntry;

/**
 * @extends ServiceEntityRepository<GlossaryEntry>
 */
class GlossaryEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GlossaryEntry::class);
    }

    /**
     * The terms of the enabled entries.
     *
     * @return list<array{from: string, to: string, source: string, target: string}>
     */
    public function findTerms(?string $from = null, ?string $to = null): array
    {
        $builder = $this->createQueryBuilder('e')
            ->select('e.sourceLanguage AS from_language', 't.language AS to_language', 'e.sourceTerm AS source', 't.term AS target')
            ->innerJoin('e.translations', 't')
            ->where('e.enabled = true')
            ->andWhere('t.language <> e.sourceLanguage')
            ->orderBy('e.sourceTerm')
            ->addOrderBy('e.id')
        ;
        if (null !== $from) {
            $builder->andWhere('e.sourceLanguage = :from')->setParameter('from', $from);
        }
        if (null !== $to) {
            $builder->andWhere('t.language = :to')->setParameter('to', $to);
        }

        /** @var list<array{from_language: string, to_language: string, source: string, target: string}> $rows */
        $rows = $builder->getQuery()->getArrayResult();

        return array_map(static fn (array $row): array => ['from' => $row['from_language'], 'to' => $row['to_language'], 'source' => $row['source'], 'target' => $row['target']], $rows);
    }
}
