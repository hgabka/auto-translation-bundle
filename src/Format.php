<?php

namespace Hgabka\AutoTranslationBundle;

/**
 * What a text contains: the providers handle the markup of HTML (tags and attributes stay untouched).
 */
enum Format: string
{
    case Text = 'text';
    case Html = 'html';
}
