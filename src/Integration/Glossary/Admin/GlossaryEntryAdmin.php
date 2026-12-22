<?php

namespace Hgabka\AutoTranslationBundle\Integration\Glossary\Admin;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Glossary\GlossaryLanguage;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Entity\GlossaryEntry;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Form\GlossaryEntryTranslationType;
use Hgabka\AutoTranslationBundle\Integration\Glossary\GlossarySynchronizer;
use InvalidArgumentException;
use LogicException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Intl\Languages;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @extends AbstractAdmin<GlossaryEntry>
 */
#[AutoconfigureTag('sonata.admin', [
    // a short code: the roles come from it (ROLE_HGABKA_AUTO_TRANSLATION_ADMIN_GLOSSARY_*)
    'code' => GlossaryEntryAdmin::CODE,
    'model_class' => GlossaryEntry::class,
    'controller' => GlossaryEntryAdminController::class,
    'manager_type' => 'orm',
    // the group of the translator-bundle; without that bundle the group of the glossary alone, with the same name
    'group' => 'hg_translator.group',
    'label' => 'hg_auto_translation.glossary.admin_label',
    'icon' => '<i class="fa fa-language"></i>',
    'label_translator_strategy' => 'sonata.admin.label.strategy.underscore',
    'translation_domain' => 'HgabkaAutoTranslationBundle',
])]
class GlossaryEntryAdmin extends AbstractAdmin
{
    public const string CODE = 'hgabka_auto_translation.admin.glossary';

    private const array FALLBACK_LANGUAGES = ['hu', 'en', 'de', 'fr', 'es', 'it'];

    private GlossarySynchronizer $synchronizer;

    /** @var list<string> */
    private array $languages = self::FALLBACK_LANGUAGES;

    #[Required]
    public function setSynchronizer(GlossarySynchronizer $synchronizer): void
    {
        $this->synchronizer = $synchronizer;
    }

    /**
     * The languages of the form: the configured ones, without them the locales of the site (hgabka/utils-bundle), then the
     * enabled locales of the framework.
     *
     * @param list<string> $configured
     * @param list<string> $enabledLocales
     *
     * @throws ParameterNotFoundException
     */
    #[Required]
    public function setLanguages(
        #[Autowire('%hgabka_auto_translation.glossary_languages%')]
        array $configured,
        #[Autowire('%kernel.enabled_locales%')]
        array $enabledLocales,
        ParameterBagInterface $parameters,
    ): void {
        // the utils bundle is not required: its parameter is there only with it
        $siteLocales = $parameters->has('hgabka_utils.available_locales') ? (array) $parameters->get('hgabka_utils.available_locales') : [];
        $locales = $configured ?: array_filter(array_map(strval(...), $siteLocales)) ?: $enabledLocales ?: self::FALLBACK_LANGUAGES;
        $this->languages = array_values(array_unique(array_map(GlossaryLanguage::code(...), $locales)));
    }

    /**
     * @throws ClientNotConfiguredException
     */
    public function isSynchronizable(): bool
    {
        return $this->synchronizer->isAvailable();
    }

    /**
     * Sends the glossary to DeepL and tells the result in a flash message. Nothing happens if DeepL is not configured.
     *
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    public function synchronize(): void
    {
        if (!$this->synchronizer->isAvailable()) {
            return;
        }

        try {
            $result = $this->synchronizer->synchronize();
            $errors = $result->errors;
        } catch (TranslationException $e) {
            $errors = ['DeepL' => $e->getMessage()];
        }

        foreach ($errors as $pair => $message) {
            $this->flash('sonata_flash_error', $this->getTranslator()->trans('hg_auto_translation.glossary.sync_failed', ['%pair%' => $pair, '%message%' => $message], 'HgabkaAutoTranslationBundle'));
        }
        if ([] === $errors) {
            $this->flash('sonata_flash_success', $this->getTranslator()->trans('hg_auto_translation.glossary.synced', [], 'HgabkaAutoTranslationBundle'));
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws MissingResourceException
     *
     * @return array<string, string> name => code
     */
    public function getLanguageChoices(): array
    {
        $choices = [];
        foreach ($this->languages as $code) {
            $name = class_exists(Languages::class) && Languages::exists($code) ? Languages::getName($code, $this->getTranslator()->trans('hg_auto_translation.glossary.locale', [], 'HgabkaAutoTranslationBundle')) : $code;
            $choices[sprintf('%s (%s)', $name, $code)] = $code;
        }

        return $choices;
    }

    /**
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    protected function postPersist(object $object): void
    {
        $this->synchronize();
    }

    protected function preUpdate(object $object): void
    {
        $object->touch();
    }

    /**
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    protected function postUpdate(object $object): void
    {
        $this->synchronize();
    }

    /**
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws ClientNotConfiguredException
     */
    protected function postRemove(object $object): void
    {
        $this->synchronize();
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->add('sync');
        $collection->add('import');
        $collection->remove('export');
        $collection->remove('show');
    }

    protected function configureActionButtons(array $buttonList, string $action, ?object $object = null): array
    {
        $buttonList = parent::configureActionButtons($buttonList, $action, $object);
        if ('list' === $action) {
            $buttonList['import'] = ['template' => '@HgabkaAutoTranslation/glossary/import_button.html.twig'];
            $buttonList['sync'] = ['template' => '@HgabkaAutoTranslation/glossary/sync_button.html.twig'];
        }

        return $buttonList;
    }

    protected function getAccessMapping(): array
    {
        return ['sync' => 'EDIT', 'import' => 'CREATE'];
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'sourceTerm';
    }

    /**
     * @throws LogicException
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('sourceTerm', null, ['label' => 'hg_auto_translation.glossary.source_term'])
            ->add('sourceLanguage', null, ['label' => 'hg_auto_translation.glossary.source_language'])
            ->add('translations', null, ['label' => 'hg_auto_translation.glossary.translations', 'template' => '@HgabkaAutoTranslation/glossary/list_translations.html.twig'])
            ->add('enabled', null, ['label' => 'hg_auto_translation.glossary.enabled', 'editable' => false])
            ->add(ListMapper::NAME_ACTIONS, null, ['label' => 'hg_auto_translation.glossary.actions', 'actions' => ['edit' => [], 'delete' => []]])
        ;
    }

    /**
     * @throws LogicException
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('sourceTerm', null, ['label' => 'hg_auto_translation.glossary.source_term'])
            ->add('sourceLanguage', null, ['label' => 'hg_auto_translation.glossary.source_language'])
            ->add('translations.term', null, ['label' => 'hg_auto_translation.glossary.term'])
            ->add('enabled', null, ['label' => 'hg_auto_translation.glossary.enabled'])
        ;
    }

    /**
     * @throws LogicException
     * @throws MissingResourceException
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $choices = $this->getLanguageChoices();
        $form
            ->with('glossary', ['label' => 'hg_auto_translation.glossary.admin_label'])
            ->add('sourceLanguage', ChoiceType::class, ['label' => 'hg_auto_translation.glossary.source_language', 'choices' => $choices, 'choice_translation_domain' => false])
            ->add('sourceTerm', TextType::class, ['label' => 'hg_auto_translation.glossary.source_term', 'empty_data' => ''])
            // the collection of Symfony with the look of Sonata: Sonata's own type wants an admin for the translations
            ->add('translations', CollectionType::class, [
                'block_prefix' => 'sonata_type_native_collection',
                'label' => 'hg_auto_translation.glossary.translations',
                'entry_type' => GlossaryEntryTranslationType::class,
                'entry_options' => ['languages' => $choices, 'label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
            ])
            ->add('enabled', CheckboxType::class, ['label' => 'hg_auto_translation.glossary.enabled', 'required' => false])
            ->add('note', TextType::class, ['label' => 'hg_auto_translation.glossary.note', 'required' => false])
            ->end()
        ;
    }

    /**
     * @throws SessionNotFoundException
     */
    private function flash(string $type, string $message): void
    {
        $session = $this->hasRequest() ? $this->getRequest()->getSession() : null;
        if ($session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
