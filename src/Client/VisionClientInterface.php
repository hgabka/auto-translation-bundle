<?php

namespace Hgabka\AutoTranslationBundle\Client;

use Hgabka\AutoTranslationBundle\Exception\TranslationException;

/**
 * A client whose model can look at a picture too (the language models; DeepL and Google only translate).
 */
interface VisionClientInterface extends TranslationClientInterface
{
    /**
     * @param string $image the bytes of the picture, a jpeg, png, gif or webp
     *
     * @throws TranslationException
     *
     * @return string the text of the answer of the model
     */
    public function describeImage(string $system, string $user, string $image, string $mimeType): string;
}
