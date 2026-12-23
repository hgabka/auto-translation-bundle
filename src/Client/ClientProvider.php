<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AiBundle\Client\AiClientProvider;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The configured providers: the built in ones, every service implementing the client interface, and the language
 * models of hgabka/ai-bundle as translators.
 */
final class ClientProvider
{
    /** @var array<string, TranslationClientInterface> */
    private array $clients = [];

    /** @var list<string> the ones configured for the translation itself */
    private array $own = [];

    /**
     * @param iterable<TranslationClientInterface> $clients
     * @param array<string, array<string, mixed>>  $llm     translation options of the language models by name, "*" for the rest
     */
    public function __construct(
        #[AutowireIterator('hgabka_auto_translation.client')]
        iterable $clients,
        #[Autowire('%hgabka_auto_translation.default_client%')]
        private readonly ?string $default = null,
        ?AiClientProvider $ai = null,
        ?HttpClientInterface $http = null,
        #[Autowire('%hgabka_auto_translation.llm%')]
        array $llm = [],
        ?GlossaryProviderInterface $glossary = null,
    ) {
        foreach ($clients as $client) {
            $this->clients[$client->getName()] = $client;
        }
        $this->own = array_keys($this->clients);

        if (null !== $ai && null !== $http) {
            foreach ($ai->registered() as $name => $model) {
                $this->clients[$name] ??= new LlmTranslationClient($model, $http, $llm[$name] ?? $llm['*'] ?? [], $glossary);
            }
        }
    }

    /**
     * The providers that can be used (the ones without an API key are left out).
     *
     * @return array<string, TranslationClientInterface>
     */
    public function all(): array
    {
        return array_filter($this->clients, static fn (TranslationClientInterface $client): bool => $client->isConfigured());
    }

    /**
     * Every registered provider, the unusable ones too (for the diagnostics).
     *
     * @return array<string, TranslationClientInterface>
     */
    public function registered(): array
    {
        return $this->clients;
    }

    /**
     * Whether the provider is registered and has what it needs.
     */
    public function has(string $name): bool
    {
        return isset($this->clients[$name]) && $this->clients[$name]->isConfigured();
    }

    /**
     * Whether the provider is registered at all, usable or not.
     */
    public function isRegistered(string $name): bool
    {
        return isset($this->clients[$name]);
    }

    /**
     * @throws ClientNotConfiguredException
     */
    public function get(string $name): TranslationClientInterface
    {
        if (!isset($this->clients[$name])) {
            throw ClientNotConfiguredException::named($name, array_keys($this->all()));
        }
        if (!$this->clients[$name]->isConfigured()) {
            throw ClientNotConfiguredException::withoutCredentials($name);
        }

        return $this->clients[$name];
    }

    /**
     * The default provider of the configuration, or the only usable one there is. Null: there is none, or the choice is the user's.
     */
    public function getDefault(): ?TranslationClientInterface
    {
        if (null !== $this->default && $this->has($this->default)) {
            return $this->clients[$this->default];
        }

        $usable = $this->all();

        if (1 === count($usable)) {
            return reset($usable);
        }

        // a key for another task of a language model does not change the translator
        $own = array_intersect_key($usable, array_flip($this->own));

        return 1 === count($own) ? reset($own) : null;
    }
}
