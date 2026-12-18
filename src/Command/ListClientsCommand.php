<?php

namespace Hgabka\AutoTranslationBundle\Command;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:auto-translation:clients', description: 'Lists the configured translation providers')]
final readonly class ListClientsCommand
{
    public function __construct(private ClientProvider $clients)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $default = $this->clients->getDefault()?->getName();
        $rows = [];
        foreach ($this->clients->registered() as $name => $client) {
            $rows[] = [$name, $client->getLabel(), $client->isConfigured() ? 'yes' : 'no (no API key)', $name === $default ? 'yes' : ''];
        }

        if ([] === $rows) {
            $io->warning('No translation provider is configured (hgabka_auto_translation.clients).');

            return Command::SUCCESS;
        }
        $io->table(['Name', 'Label', 'Ready', 'Default'], $rows);

        return Command::SUCCESS;
    }
}
