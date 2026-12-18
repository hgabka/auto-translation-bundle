<?php

namespace Hgabka\AutoTranslationBundle\Exception;

use LogicException;

class ClientNotConfiguredException extends LogicException
{
    /**
     * @param list<string> $available
     */
    public static function named(string $name, array $available): self
    {
        return new self(sprintf('The translation provider "%s" is not configured (available: %s).', $name, [] === $available ? 'none' : implode(', ', $available)));
    }

    public static function withoutCredentials(string $name): self
    {
        return new self(sprintf('The translation provider "%s" has no API key: set it (e.g. in the environment variable of the configuration).', $name));
    }
}
