<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use Hgabka\NodeBundle\Event\AbstractCopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\CopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\RecopyPageTranslationNodeEvent;
use Hgabka\UtilsBundle\Helper\SlugifierInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Copy and translate": when a page is copied from another language and the request names a provider
 * ("translate" parameter), the copy is translated before the editor sees it. A failing translation never fails the
 * copy: the page stays untranslated and the editor gets a message.
 */
final readonly class CopyTranslateListener
{
    private const string DOMAIN = 'HgabkaAutoTranslationBundle';

    public function __construct(
        private Translator $translator,
        private ClientProvider $clients,
        private EntityManagerInterface $em,
        private RequestStack $requests,
        private TranslatorInterface $messages,
        #[Autowire(service: 'hgabka_utils.slugifier')]
        private SlugifierInterface $slugifier,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[AsEventListener(event: Events::COPY_PAGE_TRANSLATION)]
    public function onCopy(CopyPageTranslationNodeEvent $event): void
    {
        $this->translate($event, true);
    }

    #[AsEventListener(event: Events::RECOPY_PAGE_TRANSLATION)]
    public function onRecopy(RecopyPageTranslationNodeEvent $event): void
    {
        $this->translate($event, false);
    }

    private function translate(AbstractCopyPageTranslationNodeEvent $event, bool $newTranslation): void
    {
        $request = $this->requests->getCurrentRequest();
        $key = $request?->query->get('translate') ?? $request?->request->get('translate');
        if (!is_string($key) || '' === $key) {
            return;
        }

        if (!$this->clients->has($key)) {
            $this->flash('warning', $this->messages->trans($this->clients->isRegistered($key) ? 'flash.not_configured' : 'flash.unknown_client', ['%client%' => $key], self::DOMAIN));

            return;
        }

        $client = $this->clients->get($key);
        $from = $event->getOriginalLanguage();
        $nodeTranslation = $event->getNodeTranslation();
        $to = (string) $nodeTranslation->getLang();
        foreach (array_filter([$from, $to]) as $language) {
            if (!$client->supportsLanguage($language)) {
                $this->flash('warning', $this->messages->trans('flash.unsupported_language', ['%client%' => $client->getLabel(), '%language%' => $language], self::DOMAIN));

                return;
            }
        }

        try {
            $page = $event->getPage();
            $result = $this->translator->translate($page, $to, $from, $key);

            // a new translation got its address from the title of the original page
            $title = $page->getTitle();
            if ($newTranslation && null !== $title && '' !== trim($title)) {
                $nodeTranslation->setTitle($title);
                $nodeTranslation->setSlug($this->slugifier->slugify($title));
            }
            // an entity with explicit change tracking (the Seo) only gets its changes saved if it is persisted again
            foreach ([$page, ...$result->objects] as $translatedObject) {
                if ($this->em->contains($translatedObject)) {
                    $this->em->persist($translatedObject);
                }
            }
            $this->em->flush();
        } catch (TranslationException $e) {
            $this->logger?->error('The copied page could not be translated.', ['exception' => $e, 'client' => $key]);
            $this->flash('error', $this->messages->trans('flash.failed', ['%client%' => $client->getLabel(), '%message%' => $e->getMessage()], self::DOMAIN));

            return;
        }

        $this->flash('success', $this->messages->trans('flash.translated', [
            '%client%' => $client->getLabel(),
            '%count%' => $result->translated,
            '%characters%' => $result->characters,
        ], self::DOMAIN));
    }

    private function flash(string $type, string $message): void
    {
        $request = $this->requests->getCurrentRequest();
        if (!$request?->hasSession()) {
            return;
        }
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
