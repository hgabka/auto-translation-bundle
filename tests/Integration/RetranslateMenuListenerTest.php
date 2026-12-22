<?php

namespace Hgabka\AutoTranslationBundle\Tests\Integration;

use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\MockObject\Exception;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Client\TranslationClientInterface;
use Hgabka\AutoTranslationBundle\Integration\Node\RetranslateMenuListener;
use Hgabka\AutoTranslationBundle\Tests\FakeClient;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Event\ConfigureActionMenuEvent;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sonata\AdminBundle\Admin\AdminInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(RetranslateMenuListener::class)]
class RetranslateMenuListenerTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    public function testOneButtonOpensTheTranslateAgainWindow(): void
    {
        $menu = $this->menuAfter(['hu', 'en'], 'en', [new FakeClient('deepl'), new FakeClient('claude'), new FakeClient('google', configured: false)]);

        $this->assertSame(['auto_translation_retranslate'], array_keys($menu->getChildren()));
        $button = $menu->getChild('auto_translation_retranslate');
        $this->assertSame('menu.retranslate', $button->getLabel());
        $this->assertSame('#retranslate', $button->getLinkAttribute('data-target'));
        $this->assertSame('modal', $button->getLinkAttribute('data-toggle'));
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    public function testNoButtonWithoutAnotherLanguageToCopyFrom(): void
    {
        $this->assertSame([], $this->menuAfter(['en'], 'en', [new FakeClient()])->getChildren());
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    public function testNoButtonWithoutAUsableProvider(): void
    {
        $this->assertSame([], $this->menuAfter(['hu', 'en'], 'en', [new FakeClient('deepl', configured: false)])->getChildren());
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    public function testNoButtonForWhoMayNotCopy(): void
    {
        $this->assertSame([], $this->menuAfter(['hu', 'en'], 'en', [new FakeClient()], copyAccess: false)->getChildren());
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    public function testNoButtonWithoutAnActivePage(): void
    {
        $menu = new MenuFactory()->createItem('root');
        $this->listener([new FakeClient()], true)->onActionMenu(new ConfigureActionMenuEvent(new MenuFactory(), $menu, null));

        $this->assertSame([], $menu->getChildren());
    }

    /**
     * @param list<string>                     $languages
     * @param list<TranslationClientInterface> $clients
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws \InvalidArgumentException
     */
    private function menuAfter(array $languages, string $active, array $clients, bool $copyAccess = true, ?string $default = null): ItemInterface
    {
        $node = new Node();
        $activeVersion = null;
        foreach ($languages as $language) {
            $translation = new NodeTranslation()->setLang($language);
            $node->addNodeTranslation($translation);
            if ($language === $active) {
                $activeVersion = new NodeVersion();
                $activeVersion->setNodeTranslation($translation);
            }
        }

        $menu = new MenuFactory()->createItem('root');
        $this->listener($clients, $copyAccess, $default)->onActionMenu(new ConfigureActionMenuEvent(new MenuFactory(), $menu, $activeVersion));

        return $menu;
    }

    /**
     * @param list<TranslationClientInterface> $clients
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     */
    private function listener(array $clients, bool $copyAccess, ?string $default = null): RetranslateMenuListener
    {
        $messages = $this->createStub(TranslatorInterface::class);
        $messages->method('trans')->willReturnArgument(0);
        $admin = $this->createStub(AdminInterface::class);
        $admin->method('hasAccess')->willReturn($copyAccess);

        return new RetranslateMenuListener(new ClientProvider($clients, $default), $messages, $admin);
    }
}
