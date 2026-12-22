<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\DeeplClient;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Repository\GlossaryEntryRepository;

/**
 * Makes the glossary of DeepL the copy of the entries: every dictionary is replaced as a whole, the ones without an entry
 * are deleted. It can be run any time again.
 */
final readonly class GlossarySynchronizer
{
    public function __construct(
        private ClientProvider $clients,
        private GlossaryEntryRepository $repository,
        private GlossaryEntryProvider $provider,
    ) {
    }

    /**
     * Whether DeepL is configured: without it there is nothing to synchronize.
     *
     * @throws ClientNotConfiguredException
     */
    public function isAvailable(): bool
    {
        return $this->clients->has('deepl') && $this->clients->get('deepl') instanceof DeeplClient;
    }

    /**
     * @throws TranslationException
     * @throws ClientNotConfiguredException
     */
    public function synchronize(): GlossarySyncResult
    {
        $this->provider->reset();
        $client = $this->isAvailable() ? $this->clients->get('deepl') : null;
        if (!$client instanceof DeeplClient) {
            throw new TranslationException('The DeepL provider is not configured.');
        }

        $dictionaries = [];
        foreach ($this->repository->findTerms() as $term) {
            $key = $term['from'] . ' > ' . $term['to'];
            $dictionaries[$key] ??= ['from' => $term['from'], 'to' => $term['to'], 'entries' => []];
            $dictionaries[$key]['entries'][$term['source']] = $term['target'];
        }

        $client->forgetGlossary();
        $glossary = $client->findGlossary();
        $configuredId = $client->getConfiguredGlossaryId();

        if (null === $glossary) {
            if (null !== $configuredId) {
                throw new TranslationException(sprintf('DeepL has no glossary with the configured id "%s".', $configuredId));
            }
            if ([] === $dictionaries) {
                return new GlossarySyncResult();
            }
            $client->createMultilingualGlossary($client->getGlossaryName(), array_values($dictionaries));

            return new GlossarySyncResult(array_keys($dictionaries));
        }

        // nothing left: the glossary that was made here goes, a configured one only loses its dictionaries
        if ([] === $dictionaries && null === $configuredId) {
            $client->deleteGlossary($glossary['id']);

            return new GlossarySyncResult(deleted: array_map(static fn (array $pair): string => $pair['from'] . ' > ' . $pair['to'], $glossary['pairs']));
        }

        $updated = $deleted = $errors = [];
        foreach ($dictionaries as $key => $dictionary) {
            try {
                $client->replaceDictionary($glossary['id'], $dictionary['from'], $dictionary['to'], $dictionary['entries']);
                $updated[] = $key;
            } catch (TranslationException $e) {
                // e.g. a language DeepL has no glossary for: the other pairs are still sent
                $errors[$key] = $e->getMessage();
            }
        }
        foreach ($glossary['pairs'] as $pair) {
            $key = $pair['from'] . ' > ' . $pair['to'];
            if (isset($dictionaries[$key])) {
                continue;
            }

            try {
                $client->deleteDictionary($glossary['id'], $pair['from'], $pair['to']);
                $deleted[] = $key;
            } catch (TranslationException $e) {
                $errors[$key] = $e->getMessage();
            }
        }

        return new GlossarySyncResult($updated, $deleted, $errors);
    }
}
