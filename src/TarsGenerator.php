<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\InputStream;
use Antlr\Antlr4\Runtime\Tree\ParseTreeWalker;

class TarsGenerator
{
    public const VERSION = '0.9';

    public function __construct(private readonly TarsGeneratorContext $context)
    {
    }

    public function generate(): void
    {
        TarsGeneratorContext::setInstance($this->context);
        $input = InputStream::fromPath($this->context->getFile());
        [$tree, $tokens] = TarsFileParser::parse($input, $this->context->getFile());

        ParseTreeWalker::default()->walk(new TarsGeneratorListener($this->context->withTokenStream($tokens)), $tree);
    }
}
