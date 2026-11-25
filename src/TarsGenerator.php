<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\CommonTokenStream;
use Antlr\Antlr4\Runtime\InputStream;
use Antlr\Antlr4\Runtime\Tree\ParseTreeWalker;
use RuntimeException;
use tars\parse\TarsLexer;
use tars\parse\TarsParser;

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
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->setBuildParseTree(true);
        $tree = $parser->root();
        $errorCount = $parser->getNumberOfSyntaxErrors();
        if ($errorCount > 0) {
            throw new RuntimeException(sprintf('Syntax error in %s: %d error(s)', $this->context->getFile(), $errorCount));
        }

        ParseTreeWalker::default()->walk(new TarsGeneratorListener($this->context->withTokenStream($tokens)), $tree);
    }
}
