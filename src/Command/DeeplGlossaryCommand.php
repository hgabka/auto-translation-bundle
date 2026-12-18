<?php

namespace Hgabka\AutoTranslationBundle\Command;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;

/**
 * Glossaries of DeepL: the terms (product names, specialist words) the translation must keep or translate in one way. The id of
 * a created glossary goes to the "glossary_id" option of the deepl client.
 */
#[AsCommand(name: 'hgabka:auto-translation:deepl-glossary', description: 'Lists, creates and deletes the glossaries of DeepL')]
final readonly class DeeplGlossaryCommand
{
    public function __construct(private ClientProvider $clients)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'list, create or delete')]
        string $action,
        #[Argument(description: 'create: the TSV/CSV file (source term, target term in a line); delete: the id of the glossary')]
        ?string $target = null,
        #[Option(description: 'create: the name of the glossary')]
        ?string $name = null,
        #[Option(description: 'create: the source language')]
        ?string $from = null,
        #[Option(description: 'create: the target language')]
        ?string $to = null,
    ): int {
        $client = $this->clients->isRegistered('deepl') ? $this->clients->get('deepl') : null;
        if (!$client instanceof DeeplClient) {
            $io->error('The DeepL provider is not configured (hgabka_auto_translation.clients.deepl).');

            return Command::FAILURE;
        }

        try {
            return match ($action) {
                'list' => $this->list($io, $client),
                'create' => $this->create($io, $client, $target, $name, $from, $to),
                'delete' => $this->delete($io, $client, $target),
                default => $this->unknown($io, $action),
            };
        } catch (TranslationException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
    }

    private function list(SymfonyStyle $io, DeeplClient $client): int
    {
        $glossaries = $client->listGlossaries();
        if ([] === $glossaries) {
            $io->note('There is no glossary.');

            return Command::SUCCESS;
        }
        $io->table(['Id', 'Name', 'From', 'To', 'Entries'], $glossaries);

        return Command::SUCCESS;
    }

    private function create(SymfonyStyle $io, DeeplClient $client, ?string $file, ?string $name, ?string $from, ?string $to): int
    {
        if (null === $file || null === $name || null === $from || null === $to) {
            $io->error('Usage: create <file> --name=<name> --from=<language> --to=<language>');

            return Command::FAILURE;
        }
        if (!is_file($file) || !is_readable($file)) {
            $io->error(sprintf('The file "%s" cannot be read.', $file));

            return Command::FAILURE;
        }

        $entries = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $columns = str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line, ',', '"', '');
            $source = trim((string) ($columns[0] ?? ''));
            $translation = trim((string) ($columns[1] ?? ''));
            if ('' !== $source && '' !== $translation) {
                $entries[$source] = $translation;
            }
        }

        $id = $client->createGlossary($name, $from, $to, $entries);
        $io->success(sprintf('Glossary created with %d entries. Set it as the "glossary_id" option of the deepl client: %s', count($entries), $id));

        return Command::SUCCESS;
    }

    private function delete(SymfonyStyle $io, DeeplClient $client, ?string $id): int
    {
        if (null === $id) {
            $io->error('Usage: delete <glossary id>');

            return Command::FAILURE;
        }
        $client->deleteGlossary($id);
        $io->success('The glossary was deleted.');

        return Command::SUCCESS;
    }

    private function unknown(SymfonyStyle $io, string $action): int
    {
        $io->error(sprintf('Unknown action "%s": list, create or delete.', $action));

        return Command::FAILURE;
    }
}
