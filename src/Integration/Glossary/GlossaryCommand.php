<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:auto-translation:glossary', description: 'Imports terms into the glossary of the admin, and sends it to DeepL')]
final readonly class GlossaryCommand
{
    public function __construct(
        private GlossarySynchronizer $synchronizer,
        private GlossaryImporter $importer,
    ) {
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws ClientNotConfiguredException
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'sync or import')]
        string $action,
        #[Argument(description: 'import: the TSV/CSV file (source term, target term in a line)')]
        ?string $file = null,
        #[Option(description: 'import: the source language')]
        ?string $from = null,
        #[Option(description: 'import: the target language')]
        ?string $to = null,
    ): int {
        if ('import' === $action) {
            if (null === $file || null === $from || null === $to || !is_file($file) || !is_readable($file)) {
                $io->error('Usage: import <readable file> --from=<language> --to=<language>');

                return Command::FAILURE;
            }
            $result = $this->importer->import((string) file_get_contents($file), $from, $to);
            $io->success(sprintf('%d entries imported.', $result['imported']));
            if ([] !== $result['skipped']) {
                $io->warning('Skipped as not valid: ' . implode(', ', $result['skipped']));
            }

            return Command::SUCCESS;
        }
        if ('sync' !== $action) {
            $io->error(sprintf('Unknown action "%s": sync or import.', $action));

            return Command::FAILURE;
        }

        try {
            $result = $this->synchronizer->synchronize();
        } catch (TranslationException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        foreach ($result->errors as $pair => $message) {
            $io->error($pair . ': ' . $message);
        }
        $io->success(sprintf('Dictionaries sent: %d, deleted: %d.', count($result->updated), count($result->deleted)));

        return $result->isSuccessful() ? Command::SUCCESS : Command::FAILURE;
    }
}
