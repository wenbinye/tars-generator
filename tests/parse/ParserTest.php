<?php

namespace tars\parse;

use Antlr\Antlr4\Runtime\CommonTokenStream;
use Antlr\Antlr4\Runtime\InputStream;
use Antlr\Antlr4\Runtime\Tree\ParseTreeWalker;
use PHPUnit\Framework\TestCase;

class ParserTest extends TestCase
{
    public function testName()
    {
        $file = __DIR__ . '/../fixtures/const.tars';
        $input = InputStream::fromPath($file);
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->setBuildParseTree(true);
        $tree = $parser->root();

        $this->assertSame(0, $parser->getNumberOfSyntaxErrors());

        $modules = $tree->moduleDef();
        $this->assertIsArray($modules);
        $this->assertCount(1, $modules);
        $moduleName = $modules[0]->moduleName();
        $this->assertNotNull($moduleName);
        $this->assertSame('test', $moduleName->getText());

        // 去掉空白和注释后的语法树文本应与源文件一致（EOF 锚点会带一个 <EOF> token）
        $expected = preg_replace('#//[^\n]*|/\*.*?\*/|\s+#s', '', file_get_contents($file));
        $this->assertSame($expected.'<EOF>', $tree->getText());
    }

    public function testDocString()
    {
        $file = __DIR__ . '/../fixtures/const.tars';
        $input = InputStream::fromPath($file);
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->setBuildParseTree(true);
        $tree = $parser->root();

        $this->assertSame(0, $parser->getNumberOfSyntaxErrors());

        ob_start();
        ParseTreeWalker::default()->walk(new DocStringListener($tokens), $tree);
        $output = ob_get_clean();

        // 每个 const 定义左侧的文档注释应能被取到
        $this->assertStringContainsString('doc for i', $output);
        $this->assertStringContainsString('// doc for s', $output);
    }

    public function testTrailingGarbageIsReportedAsSyntaxError()
    {
        $input = InputStream::fromString('module test {}; garbage');
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->setBuildParseTree(true);
        $parser->root();

        $this->assertGreaterThan(0, $parser->getNumberOfSyntaxErrors());
    }
}
