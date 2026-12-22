<?php

namespace Hgabka\AutoTranslationBundle\Translation;

use Hgabka\AutoTranslationBundle\Attribute\Translate;
use Hgabka\AutoTranslationBundle\Attribute\TranslateCollection;
use Hgabka\AutoTranslationBundle\Format;
use ReflectionClass;
use ReflectionException;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The string properties marked with #[Translate] or listed in the "objects" configuration. The configuration also
 * reaches classes that cannot carry the attribute (the ones of a bundle); it applies to the subclasses too.
 */
final class MappedObjectTranslator implements ObjectTranslatorInterface
{
    /** @var array<class-string, list<array{ReflectionProperty, null|Format}>> null: the property holds other objects */
    private array $cache = [];

    /**
     * @param array<class-string, array<string, string>> $configured property => "text", "html" or "collection" (other objects), by class
     */
    public function __construct(
        #[Autowire('%hgabka_auto_translation.objects%')]
        private readonly array $configured = [],
    ) {
    }

    /**
     * @throws ReflectionException
     */
    public function supports(object $object): bool
    {
        return [] !== $this->fields($object::class);
    }

    /**
     * @throws ReflectionException
     */
    public function extract(object $object): iterable
    {
        foreach ($this->fields($object::class) as [$property, $format]) {
            if (!$property->isInitialized($object)) {
                continue;
            }
            $value = $property->getValue($object);
            if (null === $format) {
                // the objects of a collection are translated on their own
                foreach (is_iterable($value) ? $value : [] as $item) {
                    if (is_object($item)) {
                        yield $item;
                    }
                }

                continue;
            }
            if (!is_string($value) || '' === trim($value)) {
                continue;
            }

            yield new Segment($value, $format, static function (string $translated) use ($property, $object): void {
                $property->setValue($object, $translated);
            }, $object);
        }
    }

    /**
     * @param class-string $class
     *
     * @throws ReflectionException
     *
     * @return list<array{ReflectionProperty, null|Format}>
     */
    private function fields(string $class): array
    {
        if (isset($this->cache[$class])) {
            return $this->cache[$class];
        }

        $fields = [];
        for ($reflection = new ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            foreach ($reflection->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() !== $reflection->getName() || isset($fields[$property->getName()])) {
                    continue;
                }
                foreach ($property->getAttributes(Translate::class) as $attribute) {
                    $fields[$property->getName()] = [$property, $attribute->newInstance()->format];
                }
                if ([] !== $property->getAttributes(TranslateCollection::class)) {
                    $fields[$property->getName()] = [$property, null];
                }
            }
        }

        foreach ($this->configured as $configuredClass => $properties) {
            if (!is_a($class, $configuredClass, true)) {
                continue;
            }
            foreach ($properties as $name => $format) {
                $property = $this->findProperty($class, $name);
                if (null !== $property) {
                    $fields[$name] = [$property, 'collection' === $format ? null : Format::from($format)];
                }
            }
        }

        return $this->cache[$class] = array_values($fields);
    }

    /**
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    private function findProperty(string $class, string $name): ?ReflectionProperty
    {
        for ($reflection = new ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            if ($reflection->hasProperty($name) && $reflection->getProperty($name)->getDeclaringClass()->getName() === $reflection->getName()) {
                return $reflection->getProperty($name);
            }
        }

        return null;
    }
}
