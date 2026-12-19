<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Repository\GlossaryEntryRepository;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A term of the glossary and its translations.
 */
#[ORM\Entity(repositoryClass: GlossaryEntryRepository::class)]
#[ORM\Table(name: 'hg_auto_translation_glossary_entry')]
#[ORM\UniqueConstraint(name: 'hg_glossary_entry_source', columns: ['source_language', 'source_term'])]
#[UniqueEntity(fields: ['sourceLanguage', 'sourceTerm'], errorPath: 'sourceTerm', message: 'hg_auto_translation.glossary.duplicate_term')]
class GlossaryEntry
{
    /** DeepL accepts no control characters in a term */
    public const string TERM_PATTERN = '/^[^\x00-\x1F\x7F\x{85}\x{2028}\x{2029}]*$/u';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    private string $sourceLanguage = '';

    // short enough for the unique index
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Assert\Regex(self::TERM_PATTERN, message: 'hg_auto_translation.glossary.control_characters')]
    private string $sourceTerm = '';

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $enabled = true;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    /** @var Collection<int, GlossaryEntryTranslation> */
    #[ORM\OneToMany(targetEntity: GlossaryEntryTranslation::class, mappedBy: 'entry', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $translations;

    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->sourceTerm;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSourceLanguage(): string
    {
        return $this->sourceLanguage;
    }

    public function setSourceLanguage(?string $sourceLanguage): static
    {
        $this->sourceLanguage = (string) $sourceLanguage;

        return $this;
    }

    public function getSourceTerm(): string
    {
        return $this->sourceTerm;
    }

    public function setSourceTerm(?string $sourceTerm): static
    {
        $this->sourceTerm = mb_trim((string) $sourceTerm);

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): static
    {
        $this->updatedAt = new DateTimeImmutable();

        return $this;
    }

    /**
     * @return Collection<int, GlossaryEntryTranslation>
     */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    public function getTranslation(string $language): ?GlossaryEntryTranslation
    {
        foreach ($this->translations as $translation) {
            if ($translation->getLanguage() === $language) {
                return $translation;
            }
        }

        return null;
    }

    public function addTranslation(GlossaryEntryTranslation $translation): static
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation->setEntry($this));
        }

        return $this;
    }

    public function removeTranslation(GlossaryEntryTranslation $translation): static
    {
        $this->translations->removeElement($translation);

        return $this;
    }

    #[Assert\Callback]
    public function validateLanguages(ExecutionContextInterface $context): void
    {
        $used = [$this->sourceLanguage => true];
        foreach ($this->translations as $translation) {
            if (isset($used[$translation->getLanguage()])) {
                $context->buildViolation('hg_auto_translation.glossary.duplicate_language')->atPath('translations')->addViolation();

                return;
            }
            $used[$translation->getLanguage()] = true;
        }
    }
}
