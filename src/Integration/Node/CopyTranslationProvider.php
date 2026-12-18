<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\NodeBundle\Helper\CopyTranslation\CopyTranslationProviderInterface;

/**
 * The configured providers as the options of the "copy and translate" of the node admin.
 */
final readonly class CopyTranslationProvider implements CopyTranslationProviderInterface
{
    public function __construct(private ClientProvider $clients)
    {
    }

    public function getOptions(): array
    {
        $clients = $this->clients->all();
        // the windows choose the first one: that is the default provider
        $default = $this->clients->getDefault()?->getName();
        if (null !== $default && isset($clients[$default])) {
            $clients = [$default => $clients[$default]] + $clients;
        }

        $options = [];
        foreach ($clients as $name => $client) {
            $options[$name] = $client->getLabel();
        }

        return $options;
    }
}
