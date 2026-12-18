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
        $options = [];
        foreach ($this->clients->all() as $name => $client) {
            $options[$name] = $client->getLabel();
        }

        return $options;
    }
}
