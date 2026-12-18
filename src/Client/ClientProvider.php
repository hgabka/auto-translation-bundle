<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The configured providers (the built in ones and every service implementing the client interface).
 */
final class ClientProvider
{
    /** @var array<string, TranslationClientInterface> */
    private array $clients = [];

    /**
     * @param iterable<TranslationClientInterface> $clients
     */
    public function __construct(
        #[AutowireIterator('hgabka_auto_translation.client')]
        iterable $clients,
        #[Autowire('%hgabka_auto_translation.default_client%')]
        private readonly ?string $default = null,
    ) {
        foreach ($clients as $client) {
            $this->clients[$client->getName()] = $client;
        }
    }

    /**
     * @return array<string, TranslationClientInterface>
     */
    public function all(): array
    {
        return $this->clients;
    }

    public function has(string $name): bool
    {
        return isset($this->clients[$name]);
    }

    public function get(string $name): TranslationClientInterface
    {
        return $this->clients[$name] ?? throw ClientNotConfiguredException::named($name, array_keys($this->clients));
    }

    /**
     * The default provider of the configuration, or the only one there is. Null: there is none, or the choice is the user's.
     */
    public function getDefault(): ?TranslationClientInterface
    {
        if (null !== $this->default) {
            return $this->get($this->default);
        }

        return 1 === count($this->clients) ? reset($this->clients) : null;
    }
}
