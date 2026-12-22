<?php

namespace Hgabka\AutoTranslationBundle\Translation;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\TranslationClientInterface;
use Hgabka\AutoTranslationBundle\Event\AfterTranslateEvent;
use Hgabka\AutoTranslationBundle\Event\BeforeTranslateEvent;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Format;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryProviderInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Translates the texts of an object in place: the object is collected from the object translators, the texts go to
 * the provider in as few requests as possible (the same text only once), and the translations are set back. Saving
 * the object is up to the caller.
 */
final readonly class Translator
{
    /**
     * @param iterable<ObjectTranslatorInterface> $objectTranslators
     */
    public function __construct(
        private ClientProvider $clients,
        #[AutowireIterator('hgabka_auto_translation.object_translator')]
        private iterable $objectTranslators,
        private EventDispatcherInterface $dispatcher,
        private ?CacheItemPoolInterface $memory = null,
        private int $memoryLifetime = 2592000,
        private ?GlossaryProviderInterface $glossary = null,
    ) {
    }

    /**
     * @param null|string $client the name of the provider, null: the default one
     *
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function translate(object $object, string $to, ?string $from = null, ?string $client = null): TranslationResult
    {
        $provider = $this->provider($client);
        $visited = [];
        $segments = $this->collect($object, $visited);

        $event = new BeforeTranslateEvent($object, $provider->getName(), $from, $to, $segments);
        $this->dispatcher->dispatch($event);
        $result = $this->run($provider, array_values($event->segments), $from, $to);

        $this->dispatcher->dispatch(new AfterTranslateEvent($object, $result));

        return $result;
    }

    /**
     * Translates a bare text (it does not touch any object).
     *
     * @throws ClientNotConfiguredException
     * @throws InvalidArgumentException
     */
    public function translateText(string $text, string $to, ?string $from = null, ?string $client = null, Format $format = Format::Text): string
    {
        $translated = $text;
        $segment = new Segment($text, $format, static function (string $value) use (&$translated): void {
            $translated = $value;
        });
        $this->run($this->provider($client), [$segment], $from, $to);

        return $translated;
    }

    /**
     * @param list<Segment> $segments
     *
     * @throws InvalidArgumentException
     */
    private function run(TranslationClientInterface $provider, array $segments, ?string $from, string $to): TranslationResult
    {
        // the same text is paid and sent once
        $groups = [];
        foreach ($segments as $segment) {
            $groups[$segment->format->value][$segment->text][] = $segment;
        }

        $translated = 0;
        $skipped = 0;
        $characters = 0;
        $fromMemory = 0;
        $objects = [];
        foreach ($groups as $format => $byText) {
            $format = Format::from((string) $format);
            $texts = array_map('strval', array_keys($byText));

            // what was translated before (the same provider, languages and format) is not paid again
            $answers = [];
            $missing = [];
            foreach ($texts as $text) {
                $remembered = $this->remembered($provider, $from, $to, $format, $text);
                if (null !== $remembered) {
                    $answers[$text] = $remembered;
                    ++$fromMemory;
                } else {
                    $missing[] = $text;
                }
            }
            if ([] !== $missing) {
                $results = $provider->translate($missing, $from, $to, $format);
                foreach ($missing as $position => $text) {
                    $characters += mb_strlen($text);
                    $answers[$text] = $results[$position] ?? '';
                    $this->remember($provider, $from, $to, $format, $text, $answers[$text]);
                }
            }

            foreach ($texts as $text) {
                $result = $answers[$text];
                foreach ($byText[$text] as $segment) {
                    // an empty answer for a text would blank the field
                    if ('' === trim($result)) {
                        ++$skipped;

                        continue;
                    }
                    $segment->apply($result);
                    ++$translated;
                    if (null !== $segment->owner) {
                        $objects[spl_object_id($segment->owner)] = $segment->owner;
                    }
                }
            }
        }

        return new TranslationResult($provider->getName(), $from, $to, count($segments), $translated, $skipped, $characters, array_values($objects), $fromMemory);
    }

    /**
     * @param array<int, true> $visited
     *
     * @return list<Segment>
     */
    private function collect(object $object, array &$visited): array
    {
        if (isset($visited[spl_object_id($object)])) {
            return [];
        }
        $visited[spl_object_id($object)] = true;

        $segments = [];
        foreach ($this->objectTranslators as $translator) {
            if (!$translator->supports($object)) {
                continue;
            }
            foreach ($translator->extract($object) as $item) {
                if ($item instanceof Segment) {
                    $segments[] = $item;
                } else {
                    array_push($segments, ...$this->collect($item, $visited));
                }
            }
        }

        return $segments;
    }

    private function memoryKey(TranslationClientInterface $provider, ?string $from, string $to, Format $format, string $text): string
    {
        $parts = [$provider->getName(), $from ?? '', $to, $format->value, $text];
        // a changed glossary must not be answered from the memory
        $terms = $this->glossary?->getEntries($from, $to) ?? [];
        if ([] !== $terms) {
            $parts[] = serialize($terms);
        }

        return 'hgabka_translation.' . hash('sha256', implode("\0", $parts));
    }

    /**
     * @throws InvalidArgumentException
     */
    private function remembered(TranslationClientInterface $provider, ?string $from, string $to, Format $format, string $text): ?string
    {
        if (null === $this->memory) {
            return null;
        }
        $item = $this->memory->getItem($this->memoryKey($provider, $from, $to, $format, $text));

        return $item->isHit() && is_string($item->get()) ? $item->get() : null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function remember(TranslationClientInterface $provider, ?string $from, string $to, Format $format, string $text, string $translation): void
    {
        // an empty answer is no translation: it is not worth remembering
        if (null === $this->memory || '' === trim($translation)) {
            return;
        }
        $item = $this->memory->getItem($this->memoryKey($provider, $from, $to, $format, $text));
        $item->set($translation)->expiresAfter($this->memoryLifetime);
        $this->memory->save($item);
    }

    /**
     * @throws ClientNotConfiguredException
     */
    private function provider(?string $name): TranslationClientInterface
    {
        if (null !== $name) {
            return $this->clients->get($name);
        }

        return $this->clients->getDefault() ?? throw ClientNotConfiguredException::named('(default)', array_keys($this->clients->all()));
    }
}
