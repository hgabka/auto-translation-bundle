<?php

namespace Hgabka\AutoTranslationBundle\Translation;

final readonly class TranslationResult
{
    public function __construct(
        public string $client,
        public ?string $from,
        public string $to,
        /** the texts found in the object */
        public int $segments,
        /** the texts that were translated */
        public int $translated,
        /** the texts left as they were (the provider returned nothing for them) */
        public int $skipped,
        /** the characters sent to the provider (the unit of the billing) */
        public int $characters,
    ) {
    }
}
