<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Form;

use Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntryTranslation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\AccessException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GlossaryEntryTranslationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('language', ChoiceType::class, [
                'label' => 'hg_auto_translation.glossary.language',
                'choices' => $options['languages'],
                'choice_translation_domain' => false,
            ])
            ->add('term', TextType::class, ['label' => 'hg_auto_translation.glossary.term', 'empty_data' => ''])
        ;
    }

    /**
     * @throws AccessException
     * @throws UndefinedOptionsException
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GlossaryEntryTranslation::class, 'translation_domain' => 'HgabkaAutoTranslationBundle']);
        $resolver->setRequired('languages');
        $resolver->setAllowedTypes('languages', 'array');
    }
}
