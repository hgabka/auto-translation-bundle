<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryFile;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryLanguage;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntry;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntryTranslation;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Repository\GlossaryEntryRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Takes a TSV/CSV file of one language pair over into the entries: an existing term gets the translation of the file.
 */
final readonly class GlossaryImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GlossaryEntryRepository $repository,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     *
     * @return array{imported: int, skipped: list<string>} the skipped source terms are not valid for a glossary
     */
    public function import(string $content, string $from, string $to): array
    {
        $from = GlossaryLanguage::code($from);
        $to = GlossaryLanguage::code($to);
        $imported = 0;
        $skipped = [];
        foreach (GlossaryFile::parse($content) as $source => $target) {
            $source = (string) $source;
            $entry = $this->repository->findOneBy(['sourceLanguage' => $from, 'sourceTerm' => mb_trim($source)])
                ?? new GlossaryEntry()->setSourceLanguage($from)->setSourceTerm($source);
            $translation = $entry->getTranslation($to);
            $previous = $translation?->getTerm();
            if (null === $translation) {
                $translation = new GlossaryEntryTranslation()->setLanguage($to);
                $entry->addTranslation($translation);
            }
            $translation->setTerm($target);

            if (count($this->validator->validate($entry)) > 0) {
                $skipped[] = $source;
                // nothing of the invalid row may be saved
                if (null === $previous) {
                    $entry->removeTranslation($translation);
                } else {
                    $translation->setTerm($previous);
                }

                continue;
            }

            $this->entityManager->persist($entry->touch());
            // the unique check of the next row has to see this one
            $this->entityManager->flush();
            ++$imported;
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }
}
