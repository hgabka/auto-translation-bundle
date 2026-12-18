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
        /**
         * The objects whose texts were replaced: the caller saves them (an entity with explicit change tracking
         * only gets its changes flushed if it is persisted again).
         *
         * @var list<object>
         */
        public array $objects = [],
        /** the texts taken from the translation memory (they were not sent to the provider, nor paid) */
        public int $fromMemory = 0,
    ) {
    }
}
