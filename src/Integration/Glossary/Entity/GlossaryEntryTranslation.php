<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'hg_auto_translation_glossary_translation')]
#[ORM\UniqueConstraint(name: 'hg_glossary_translation_language', columns: ['entry_id', 'language'])]
class GlossaryEntryTranslation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: GlossaryEntry::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?GlossaryEntry $entry = null;

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    private string $language = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Assert\Regex(GlossaryEntry::TERM_PATTERN, message: 'hg_auto_translation.glossary.control_characters')]
    private string $term = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntry(): ?GlossaryEntry
    {
        return $this->entry;
    }

    public function setEntry(GlossaryEntry $entry): static
    {
        $this->entry = $entry;

        return $this;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): static
    {
        $this->language = (string) $language;

        return $this;
    }

    public function getTerm(): string
    {
        return $this->term;
    }

    public function setTerm(?string $term): static
    {
        $this->term = mb_trim((string) $term);

        return $this;
    }
}
