<?php

namespace Hgabka\AutoTranslationBundle\Tests\Glossary;

use PHPUnit\Framework\ExpectationFailedException;
use Hgabka\AutoTranslationBundle\Integration\Glossary\Admin\GlossaryEntryAdmin;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The code of the admin is public: the roles of the projects come from it.
 */
#[CoversNothing]
class GlossaryAdminTagTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     */
    public function testTheAdminHasAShortCode(): void
    {
        $tag = new ReflectionClass(GlossaryEntryAdmin::class)->getAttributes(AutoconfigureTag::class)[0]->getArguments();

        $this->assertSame('hgabka_auto_translation.admin.glossary', $tag[1]['code']);
    }
}
