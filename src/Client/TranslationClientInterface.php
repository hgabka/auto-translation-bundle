<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Format;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A translation provider. Implement it (and it is registered by autoconfiguration) to add another one:
 * it shows up in the list of the providers next to the built in ones.
 */
#[AutoconfigureTag('hgabka_auto_translation.client')]
interface TranslationClientInterface
{
    /**
     * The key of the provider in the configuration and on the forms (e.g. "deepl").
     */
    public function getName(): string;

    public function getLabel(): string;

    /**
     * Whether the provider can be used: it has what it needs (an API key). A provider that is not configured (e.g. the
     * key comes from an environment variable that is empty) is not offered and not chosen as the default.
     */
    public function isConfigured(): bool;

    /**
     * @param string $locale e.g. "hu" or "en_GB"
     */
    public function supportsLanguage(string $locale): bool;

    /**
     * @param list<string> $texts
     * @param null|string  $from  null: the provider detects the language
     *
     * @return list<string> the translations, in the order of the texts
     */
    public function translate(array $texts, ?string $from, string $to, Format $format = Format::Text): array;
}
