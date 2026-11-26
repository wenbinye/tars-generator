<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\CommonTokenStream;
use Antlr\Antlr4\Runtime\InputStream;
use RuntimeException;
use tars\parse\Context\RootContext;
use tars\parse\TarsLexer;
use tars\parse\TarsParser;

/**
 * tars 文件的解析入口：语法错误会中断解析，并带上行列号。
 *
 * 词法错误（如真实项目中常见的 `$param` 写法里的 `$`）由词法分析器自行跳过，不视为错误。
 */
final class TarsFileParser
{
    /**
     * @return array{0: RootContext, 1: CommonTokenStream}
     *
     * @throws RuntimeException 存在语法错误
     */
    public static function parse(InputStream $input, string $file): array
    {
        $collector = new SyntaxErrorCollector();
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->addErrorListener($collector);
        $parser->setBuildParseTree(true);
        $tree = $parser->root();
        if ($collector->hasErrors()) {
            throw new RuntimeException(sprintf('Syntax error in %s: %s', $file, implode('; ', $collector->getMessages())));
        }

        return [$tree, $tokens];
    }
}
