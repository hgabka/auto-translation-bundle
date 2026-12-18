<?php

namespace Hgabka\AutoTranslationBundle\Exception;

use RuntimeException;

/**
 * A provider could not translate (wrong key, quota, unreachable service, unusable answer).
 */
class TranslationException extends RuntimeException
{
}
