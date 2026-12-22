<?php

namespace Hgabka\AutoTranslationBundle\Integration\Node;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\Integration\Messenger\TranslatePageMessage;
use Hgabka\NodeBundle\Event\AbstractCopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\CopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\RecopyPageTranslationNodeEvent;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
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
        private PageTranslationApplier $applier,
        private ClientProvider $clients,
        private RequestStack $requests,
        private TranslatorInterface $messages,
        private ?LoggerInterface $logger = null,
        #[Autowire('%hgabka_auto_translation.async%')]
        private bool $async = false,
        private ?MessageBusInterface $bus = null,
    ) {
    }

    /**
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    #[AsEventListener(event: Events::COPY_PAGE_TRANSLATION)]
    public function onCopy(CopyPageTranslationNodeEvent $event): void
    {
        $this->translate($event, true);
    }

    /**
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    #[AsEventListener(event: Events::RECOPY_PAGE_TRANSLATION)]
    public function onRecopy(RecopyPageTranslationNodeEvent $event): void
    {
        $this->translate($event, false);
    }

    /**
     * @throws BadRequestException
     * @throws ExceptionInterface
     * @throws InvalidArgumentException
     * @throws ClientNotConfiguredException
     * @throws ORMException
     * @throws SessionNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws \Psr\Cache\InvalidArgumentException
     */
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

        $page = $event->getPage();
        if ($this->async && null !== $this->bus) {
            // the page is already copied: the translation comes when the worker has done it
            $this->bus->dispatch(new TranslatePageMessage((int) $event->getNodeVersion()->getId(), (string) $from, $key, $newTranslation));
            $this->flash('info', $this->messages->trans('flash.queued', ['%client%' => $client->getLabel()], self::DOMAIN));

            return;
        }

        try {
            $result = $this->applier->apply($page, $nodeTranslation, $from, $key, $newTranslation);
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

    /**
     * @throws SessionNotFoundException
     */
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
