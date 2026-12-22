<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Event\ConfigureActionMenuEvent;
use Hgabka\NodeBundle\Event\Events;
use InvalidArgumentException;
use Sonata\AdminBundle\Admin\AdminInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The "translate again" button of the page editor: it opens the "translate again" window of the node bundle, which makes a
 * new, translated draft of the page from another language (nothing is published). It is only there when the window is:
 * the node has another language and the user may copy.
 */
final readonly class RetranslateMenuListener
{
    private const string DOMAIN = 'HgabkaAutoTranslationBundle';

    /**
     * @param AdminInterface<Node> $nodeAdmin
     */
    public function __construct(
        private ClientProvider $clients,
        private TranslatorInterface $messages,
        #[Autowire(service: 'hgabka_node.admin.node')]
        private AdminInterface $nodeAdmin,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    #[AsEventListener(event: Events::CONFIGURE_ACTION_MENU)]
    public function onActionMenu(ConfigureActionMenuEvent $event): void
    {
        $version = $event->getActiveNodeVersion();
        $nodeTranslation = $version?->getNodeTranslation();
        $options = $this->clients->all();
        if (null === $nodeTranslation || [] === $options || !$this->nodeAdmin->hasAccess('copy')) {
            return;
        }

        $hasOtherLanguage = false;
        foreach ($nodeTranslation->getNode()->getNodeTranslations(true) as $translation) {
            if ($translation->getLang() !== $nodeTranslation->getLang()) {
                $hasOtherLanguage = true;

                break;
            }
        }
        if (!$hasOtherLanguage) {
            return;
        }

        // one button: it opens the "translate again" window of the node bundle, where the provider is chosen
        $event->getMenu()->addChild('auto_translation_retranslate', [
            'label' => $this->messages->trans('menu.retranslate', [], self::DOMAIN),
            'uri' => '#',
            'linkAttributes' => [
                'class' => 'btn btn-default btn--raise-on-hover',
                'data-toggle' => 'modal',
                'data-keyboard' => 'true',
                'data-target' => '#retranslate',
            ],
        ]);
    }
}
