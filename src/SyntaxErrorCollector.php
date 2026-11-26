<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\Error\Exceptions\RecognitionException;
use Antlr\Antlr4\Runtime\Error\Listeners\BaseErrorListener;
use Antlr\Antlr4\Runtime\Recognizer;

/**
 * 收集语法错误，附带行列号。
 *
 * ANTLR 的 PHP 运行时没有默认错误监听器，需要显式挂载才能拿到错误详情。
 * 只挂在 parser 上：词法错误（如 `$param` 写法里的 `$`）由词法分析器自行跳过，视为可容忍。
 */
class SyntaxErrorCollector extends BaseErrorListener
{
    /**
     * @var string[]
     */
    private array $messages = [];

    public function syntaxError(
        Recognizer $recognizer,
        ?object $offendingSymbol,
        int $line,
        int $charPositionInLine,
        string $msg,
        ?RecognitionException $exception,
    ): void {
        $this->messages[] = sprintf('line %d:%d %s', $line, $charPositionInLine, $msg);
    }

    public function hasErrors(): bool
    {
        return [] !== $this->messages;
    }

    /**
     * @return string[]
     */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
