<?php

namespace Hgabka\AutoTranslationBundle\Command;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Format;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:auto-translation:translate', description: 'Translates a text (to try a provider and its configuration)')]
final readonly class TranslateTextCommand
{
    public function __construct(private Translator $translator)
    {
    }

    /**
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The text to translate')]
        string $text,
        #[Argument(description: 'Target language, e.g. en')]
        string $to,
        #[Option(description: 'Source language (empty: the provider detects it)')]
        ?string $from = null,
        #[Option(description: 'Provider (empty: the default one)')]
        ?string $client = null,
        #[Option(description: 'The text is HTML')]
        bool $html = false,
    ): int {
        try {
            $io->writeln($this->translator->translateText($text, $to, $from, $client, $html ? Format::Html : Format::Text));
        } catch (TranslationException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
