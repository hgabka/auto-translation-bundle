<?php

namespace Hgabka\AutoTranslationBundle\Integration\Messenger;

/**
 * "Translate the page of this node version": the page was copied from another language and the translation is done by a worker.
 */
final readonly class TranslatePageMessage
{
    public function __construct(
        public int $nodeVersionId,
        public string $from,
        public string $client,
        public bool $newTranslation,
    ) {
    }
}
