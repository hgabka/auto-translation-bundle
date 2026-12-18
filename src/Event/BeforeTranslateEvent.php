<?php

namespace Hgabka\AutoTranslationBundle\Event;

use Hgabka\AutoTranslationBundle\Translation\Segment;

/**
 * Dispatched before the texts of an object go to the provider: a listener can remove (e.g. the texts that must not
 * be translated) or add segments.
 */
final class BeforeTranslateEvent
{
    /**
     * @param array<int, Segment> $segments a listener may leave gaps in the list
     */
    public function __construct(
        public readonly object $object,
        public readonly string $client,
        public readonly ?string $from,
        public readonly string $to,
        public array $segments,
    ) {
    }
}
