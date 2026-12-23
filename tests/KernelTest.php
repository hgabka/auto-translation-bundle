<?php

namespace Hgabka\AutoTranslationBundle\Tests;

use Hgabka\AutoTranslationBundle\Exception\ClientNotConfiguredException;
use Random\RandomException;
use Symfony\Component\Filesystem\Exception\IOException;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use PHPUnit\Framework\Exception;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Hgabka\AiBundle\HgabkaAiBundle;
use Hgabka\AutoTranslationBundle\Client\ClientProvider;
use Hgabka\AutoTranslationBundle\Exception\TranslationException;
use Hgabka\AutoTranslationBundle\HgabkaAutoTranslationBundle;
use Hgabka\AutoTranslationBundle\Translation\Translator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The bundle in a small application: the configuration, the attributes and the services together.
 */
#[CoversNothing]
class KernelTest extends TestCase
{
    private static string $directory;

    /**
     * @throws RandomException
     */
    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/hg_auto_translation_' . bin2hex(random_bytes(4));
    }

    /**
     * @throws IOException
     */
    public static function tearDownAfterClass(): void
    {
        new Filesystem()->remove(self::$directory);
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function testOnlyTheConfiguredProvidersExist(): void
    {
        $kernel = $this->kernel(['clients' => ['deepl' => ['api_key' => 'k'], 'claude' => ['api_key' => 'c']]]);
        $kernel->boot();

        $this->assertSame(['claude', 'deepl'], $this->sorted(array_map(strval(...), array_keys($this->clients($kernel)->all()))));
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function testACustomProviderIsRegisteredByAutoconfiguration(): void
    {
        $kernel = $this->kernel(['clients' => ['deepl' => ['api_key' => 'k']]], custom: true);
        $kernel->boot();

        $this->assertSame(['deepl', 'fake'], $this->sorted(array_map(strval(...), array_keys($this->clients($kernel)->all()))));
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTranslatesThroughTheConfiguredProviderAndMappedClasses(): void
    {
        $kernel = $this->kernel(
            ['default_client' => 'deepl', 'clients' => ['deepl' => ['api_key' => 'k']], 'objects' => [Plain::class => ['headline' => 'text']]],
            answers: [['translations' => [['text' => 'Hi']]]],
        );
        $kernel->boot();
        $plain = new Plain();

        $this->translator($kernel)->translate($plain, 'en', 'hu');

        $this->assertSame('Hi', $plain->headline);
        $this->assertSame('Note', $plain->note);
    }

    /**
     * @throws CommandNotFoundException
     * @throws ExpectationFailedException
     * @throws RuntimeException
     * @throws ServiceNotFoundException
     */
    public function testAProviderWithAnEmptyKeyIsRegisteredButNotOffered(): void
    {
        // a literal empty key is a configuration error; an environment variable that is empty is what happens in real life
        $_ENV['AT_TEST_EMPTY_KEY'] = $_SERVER['AT_TEST_EMPTY_KEY'] = '';
        putenv('AT_TEST_EMPTY_KEY=');

        $kernel = $this->kernel(['clients' => ['deepl' => ['api_key' => '%env(AT_TEST_EMPTY_KEY)%'], 'claude' => ['api_key' => 'c']]]);
        $kernel->boot();
        $clients = $this->clients($kernel);

        $this->assertSame(['claude'], array_keys($clients->all()));
        $this->assertSame(['claude', 'deepl'], $this->sorted(array_map(strval(...), array_keys($clients->registered()))));
        $this->assertSame('claude', $clients->getDefault()?->getName());

        $list = new CommandTester(new Application($kernel)->find('hgabka:auto-translation:clients'));
        $list->execute([]);
        $this->assertStringContainsString('no (no API key)', $list->getDisplay());
    }

    /**
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws ClientNotConfiguredException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function testTheTranslationMemoryIsOnByDefaultAndCanBeTurnedOff(): void
    {
        $config = ['default_client' => 'deepl', 'clients' => ['deepl' => ['api_key' => 'k']]];

        // one answer only: the second translation of the same text must come from the memory
        $kernel = $this->kernel($config + ['memory' => ['pool' => 'cache.app']], answers: [['translations' => [['text' => 'Hi']]]]);
        $kernel->boot();
        $this->translator($kernel)->translateText('Szia', 'en', 'hu');
        $this->assertSame('Hi', $this->translator($kernel)->translateText('Szia', 'en', 'hu'));

        $off = $this->kernel($config + ['memory' => ['enabled' => false]], answers: [['translations' => [['text' => 'Hi']]]]);
        $off->boot();
        $this->translator($off)->translateText('Szia', 'en', 'hu');
        $this->expectException(TranslationException::class);
        $this->translator($off)->translateText('Szia', 'en', 'hu');
    }

    /**
     * @throws CommandNotFoundException
     * @throws ExpectationFailedException
     * @throws RuntimeException
     */
    public function testTheCommandsAreRegisteredByTheirAttributes(): void
    {
        $kernel = $this->kernel(['clients' => ['deepl' => ['api_key' => 'k']]], answers: [['translations' => [['text' => 'Hello']]]]);
        $application = new Application($kernel);

        $translate = new CommandTester($application->find('hgabka:auto-translation:translate'));
        $translate->execute(['text' => 'Szia', 'to' => 'en', '--from' => 'hu']);
        $this->assertSame(0, $translate->getStatusCode());
        $this->assertStringContainsString('Hello', $translate->getDisplay());

        $list = new CommandTester($application->find('hgabka:auto-translation:clients'));
        $list->execute([]);
        $this->assertStringContainsString('DeepL', $list->getDisplay());
    }

    /**
     * @throws CommandNotFoundException
     * @throws ExpectationFailedException
     * @throws RuntimeException
     */
    public function testACommandReportsAnUnusableProvider(): void
    {
        $kernel = $this->kernel(['clients' => ['deepl' => ['api_key' => 'k']]], answers: []);
        $application = new Application($kernel);

        $translate = new CommandTester($application->find('hgabka:auto-translation:translate'));
        $translate->execute(['text' => 'Szia', 'to' => 'en']);

        $this->assertSame(1, $translate->getStatusCode());
        $this->assertStringContainsString('not reachable', $translate->getDisplay());
    }

    public function testTheModelsOfTheAiBundleTranslateWithoutAKeyOfTheirOwn(): void
    {
        $answer = ['content' => [['type' => 'text', 'text' => '{"translations": ["Hello"]}']]];
        $kernel = $this->kernel(
            ['clients' => ['deepl' => ['api_key' => 'k'], 'claude' => ['model' => 'translator-model']]],
            answers: [$answer],
            ai: ['clients' => ['claude' => ['api_key' => 'c']]],
        );
        $kernel->boot();
        $clients = $this->clients($kernel);

        $this->assertSame(['claude', 'deepl'], $this->sorted(array_map(strval(...), array_keys($clients->all()))));
        // the key for the other tasks does not change the translator
        $this->assertSame('deepl', $clients->getDefault()?->getName());
        $this->assertSame(['Hello'], $clients->get('claude')->translate(['Szia'], 'hu', 'en'));
    }

    public function testAModelOfTheAiBundleCanBeTheDefaultTranslator(): void
    {
        $kernel = $this->kernel(['default_client' => 'claude', 'clients' => ['deepl' => ['api_key' => 'k']]], ai: ['clients' => ['claude' => ['api_key' => 'c']]]);
        $kernel->boot();

        $this->assertSame('claude', $this->clients($kernel)->getDefault()?->getName());
    }

    /**
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    private function clients(Kernel $kernel): ClientProvider
    {
        $clients = $kernel->getContainer()->get('test_clients');
        $this->assertInstanceOf(ClientProvider::class, $clients);

        return $clients;
    }

    /**
     * @throws Exception
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    private function translator(Kernel $kernel): Translator
    {
        $translator = $kernel->getContainer()->get('test_translator');
        $this->assertInstanceOf(Translator::class, $translator);

        return $translator;
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    /**
     * @param array<string, mixed>       $config
     * @param list<array<string, mixed>> $answers
     * @param ?array<string, mixed>      $ai      the configuration of hgabka/ai-bundle, null: not registered
     */
    private function kernel(array $config, bool $custom = false, array $answers = [], ?array $ai = null): Kernel
    {
        $directory = self::$directory . '/' . md5(serialize([$config, $custom, $answers, $ai]) . $this->name());

        return new class($config, $directory, $custom, $answers, $ai) extends Kernel {
            use MicroKernelTrait;

            /**
             * @param array<string, mixed>       $config
             * @param list<array<string, mixed>> $answers
             * @param ?array<string, mixed>      $ai
             */
            public function __construct(private readonly array $config, private readonly string $directory, private readonly bool $custom, private readonly array $answers, private readonly ?array $ai)
            {
                parent::__construct('test_' . substr(md5($directory), 0, 8), false);
            }

            public function registerBundles(): iterable
            {
                return [new FrameworkBundle(), new HgabkaAutoTranslationBundle(), ...(null === $this->ai ? [] : [new HgabkaAiBundle()])];
            }

            public function getCacheDir(): string
            {
                return $this->directory . '/cache';
            }

            public function getLogDir(): string
            {
                return $this->directory . '/log';
            }

            public function getProjectDir(): string
            {
                return $this->directory;
            }

            /**
             * @throws InvalidArgumentException
             */
            protected function configureContainer(ContainerConfigurator $container): void
            {
                $container->extension('framework', ['secret' => 's', 'test' => false]);
                $container->extension('hgabka_auto_translation', $this->config);
                if (null !== $this->ai) {
                    $container->extension('hgabka_ai', $this->ai);
                }

                $services = $container->services();
                $services->alias('test_clients', ClientProvider::class)->public();
                $services->alias('test_translator', Translator::class)->public();
                $services->set('http_client', ScriptedHttpClient::class)->args([$this->answers]);
                if ($this->custom) {
                    $services->set(FakeClient::class)->autoconfigure();
                }
            }
        };
    }
}
