<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\CommonTokenStream;
use Antlr\Antlr4\Runtime\Error\Listeners\DiagnosticErrorListener;
use Antlr\Antlr4\Runtime\InputStream;
use Antlr\Antlr4\Runtime\Tree\ParseTreeWalker;
use PHPUnit\Framework\TestCase;
use tars\parse\TarsLexer;
use tars\parse\TarsParser;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class TarsGeneratorTest extends TestCase
{
    private InMemoryGenerateStrategy $generateStrategy;

    public function testSimple()
    {
        $code = file_get_contents(__DIR__.'/fixtures/servant/const.tars');
        // echo $code, "\n";
        $input = InputStream::fromString($code);
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->addErrorListener(new DiagnosticErrorListener());
        $parser->setBuildParseTree(true);
        $tree = $parser->root();

        ParseTreeWalker::default()->walk(new TarsMergeListener($tokens), $tree);
        $this->assertTrue(true);
    }

    public function testMerge()
    {
        $code = implode("\n", array_map('file_get_contents', glob(__DIR__.'/fixtures/servant/*.tars')));
        // echo $code, "\n";
        $input = InputStream::fromString($code);
        $lexer = new TarsLexer($input);
        $tokens = new CommonTokenStream($lexer);
        $parser = new TarsParser($tokens);
        $parser->addErrorListener(new DiagnosticErrorListener());
        $parser->setBuildParseTree(true);
        $tree = $parser->root();

        $listener = new TarsMergeListener();
        ParseTreeWalker::default()->walk($listener, $tree);
        echo implode("\n", $listener->getModules());
        $this->assertCount(1, $listener->getModules());
    }

    public function testConst()
    {
        $file = __DIR__.'/fixtures/const.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        // var_export($codes);
        $this->assertStringEqualsFile(__DIR__.'/fixtures/generated/const.php',
            $codes['/tmp/src/integration/test/Constants.php']);
    }

    public function testInclude()
    {
        $file = __DIR__.'/fixtures/servant/interface.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        $this->assertStringEqualsFile(__DIR__.'/fixtures/generated/interface.php',
            $codes['/tmp/src/integration/demo/HelloServant.php']);
    }

    public function testEnum()
    {
        $file = __DIR__.'/fixtures/enum.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        // var_export($codes);
        $this->assertStringEqualsFile(__DIR__.'/fixtures/generated/enum.php',
            $codes['/tmp/src/integration/test/TE.php']);
    }

    public function testStruct()
    {
        $file = __DIR__.'/fixtures/struct.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        // var_export($codes);
        $this->assertStringEqualsFile(__DIR__.'/fixtures/generated/struct.php',
            $codes['/tmp/src/integration/test/SimpleStruct.php']);
    }

    public function testStructOpenapi()
    {
        $file = __DIR__.'/fixtures/struct.tars';
        $generator = new TarsGenerator($this->createContext(true)->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/struct_openapi.php',
            $codes['/tmp/src/integration/test/SimpleStruct.php']
        );
    }

    public function testStrictType()
    {
        $file = __DIR__.'/fixtures/struct.tars';
        $generator = new TarsGenerator($this->createContext(strictType: false, protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();
        $codes = $this->generateStrategy->getCodes();
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/struct_no_strict_type.php',
            $codes['/tmp/src/integration/test/SimpleStruct.php']
        );
    }


    public function testInterface()
    {
        $file = __DIR__.'/fixtures/healthcheck.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        // var_export($codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/HealthCheck.php',
            $codes['/tmp/src/integration/test/HealthCheckServant.php']
        );
    }

    public function testOpenrpcMetadataGeneration(): void
    {
        $file = __DIR__.'/fixtures/openrpc-metadata.tars';
        $generator = new TarsGenerator(
            $this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file)
        );
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertArrayHasKey('/tmp/src/integration/demo/EmployeeServiceServant.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/openrpc-interface.php',
            $codes['/tmp/src/integration/demo/EmployeeServiceServant.php']
        );
    }

    public function testOpenrpcMetadataExtension(): void
    {
        $file = __DIR__.'/fixtures/openrpc-example.tars';
        $generator = new TarsGenerator(
            $this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file)
        );
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertArrayHasKey('/tmp/src/integration/demo/EmployeeServiceServant.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/openrpc-employee-service.php',
            $codes['/tmp/src/integration/demo/EmployeeServiceServant.php']
        );
        $this->assertArrayHasKey('/tmp/src/integration/demo/EmployeeDTO.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/openrpc-employee-dto.php',
            $codes['/tmp/src/integration/demo/EmployeeDTO.php']
        );
        $this->assertArrayHasKey('/tmp/src/integration/demo/DepartmentDTO.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/openrpc-department-dto.php',
            $codes['/tmp/src/integration/demo/DepartmentDTO.php']
        );
        $this->assertArrayHasKey('/tmp/src/integration/demo/PageResult.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/openrpc-page-result.php',
            $codes['/tmp/src/integration/demo/PageResult.php']
        );
    }



    public function testDocBlockMetadata(): void
    {
        $file = __DIR__.'/fixtures/docblock-metadata.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertCount(1, $codes);
        $code = (string) array_values($codes)[0];

        // 行注释之后的 /** */ 仍应被识别
        $this->assertStringContainsString('查询用户', $code);
        $this->assertStringContainsString('根据用户 ID 查询', $code);
        // @param 支持 $ 前缀与含空格的泛型
        $this->assertStringContainsString('@param int $uid 用户 ID', $code);
        $this->assertStringContainsString('@param array<string, string> $tags 标签', $code);
        // 未建模的标签应保留
        $this->assertStringContainsString('@throws \\DemoException 1011400 "调用失败"', $code);
        $this->assertStringContainsString('@deprecated use findV2', $code);
    }

    public function testSingleLineParamDocBlockIsNotDuplicated(): void
    {
        $file = __DIR__.'/fixtures/single-line-param.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $code = (string) array_values($codes)[0];
        $this->assertSame(1, substr_count($code, '@param int $id'));
        $this->assertStringNotContainsString('@tars-', $code);
    }

    public function testParamDescriptionWithUnsignedType(): void
    {
        $file = __DIR__.'/fixtures/param-unsigned.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $code = (string) array_values($codes)[0];
        $this->assertStringContainsString('$count 数量', $code);
    }

    public function testParamDescriptionWithCustomType(): void
    {
        $file = __DIR__.'/fixtures/param-custom-type.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $code = (string) array_values($this->generateStrategy->getCodes())[1];
        $this->assertStringContainsString('@param EmployeeDTO $employee 员工对象', $code);
    }

    public function testParamDescriptionAfterComma(): void
    {
        $file = __DIR__.'/fixtures/param-comma.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $code = (string) array_values($this->generateStrategy->getCodes())[0];
        $this->assertStringContainsString('@param int $count 数量', $code);
    }

    public function testTagOnOpeningLineIsNotDuplicated(): void
    {
        $file = __DIR__.'/fixtures/tag-on-opening-line.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $code = (string) array_values($this->generateStrategy->getCodes())[0];
        $this->assertSame(1, substr_count($code, '@param int $id 编号'));
        $this->assertSame(1, substr_count($code, '@return string'));
    }

    public function testTarsProtocolKeepsOriginalTagNames(): void
    {
        $file = __DIR__.'/fixtures/single-line-param.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();

        $code = (string) array_values($this->generateStrategy->getCodes())[0];
        $this->assertStringContainsString('@param int $id', $code);
        $this->assertStringNotContainsString('@tars-', $code);
    }

    public function testBoolLiteralValuesAreAccepted(): void
    {
        $file = __DIR__.'/fixtures/bool_literal.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $struct = (string) ($codes['/tmp/src/integration/demo/Flag.php'] ?? '');
        $this->assertStringContainsString('$isEmptyPass = false', $struct);
        $this->assertStringContainsString('$verbose = true', $struct);
        $this->assertStringContainsString('public const ENABLED = true;', (string) ($codes['/tmp/src/integration/demo/Constants.php'] ?? ''));
    }

    public function testDollarPrefixedParameterNameIsTolerated(): void
    {
        // 真实项目的 tars 文件里常见 `$param` 写法，$ 被词法分析跳过后参数名照常解析
        $file = '/tmp/tars-gen-dollar-param.tars';
        file_put_contents($file, 'module demo { struct Req { 0 require int id; }; interface Hello { void save(Req $req); }; };');
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));

        try {
            $generator->generate();
            $code = (string) ($this->generateStrategy->getCodes()['/tmp/src/integration/demo/HelloServant.php'] ?? '');
            $this->assertStringContainsString('public function save(Req $req): void;', $code);
        } finally {
            @unlink($file);
        }
    }

    public function testByteFieldDefaultValue(): void
    {
        $file = __DIR__.'/fixtures/byte_field.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertCount(1, $codes);
        $code = (string) array_values($codes)[0];
        $this->assertStringContainsString('public int $b = 0;', $code);
    }

    public function testVectorByteTars()
    {
        $file = __DIR__.'/fixtures/vector_byte.tars';
        $generator = new TarsGenerator($this->createContext()->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertArrayHasKey('/tmp/src/integration/test/A.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/vector_byte_tars.php',
            $codes['/tmp/src/integration/test/A.php']
        );
        $this->assertArrayHasKey('/tmp/src/integration/test/BServant.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/vector_byte_tars_servant.php',
            $codes['/tmp/src/integration/test/BServant.php']
        );
    }

    public function testVectorByteJsonrpc()
    {
        $file = __DIR__.'/fixtures/vector_byte.tars';
        $generator = new TarsGenerator($this->createContext(protocol: GeneratorConfig::PROTOCOL_JSONRPC)->withFile($file));
        $generator->generate();

        $codes = $this->generateStrategy->getCodes();
        $this->assertArrayHasKey('/tmp/src/integration/test/A.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/vector_byte_jsonrpc.php',
            $codes['/tmp/src/integration/test/A.php']
        );
        $this->assertArrayHasKey('/tmp/src/integration/test/BServant.php', $codes);
        $this->assertStringEqualsFile(
            __DIR__.'/fixtures/generated/vector_byte_jsonrpc_servant.php',
            $codes['/tmp/src/integration/test/BServant.php']
        );
    }

    /**
     * @return TarsGeneratorContext
     */
    private function createContext(bool $enableOpenapi = false, bool $strictType = true, string $protocol = GeneratorConfig::PROTOCOL_TARS): TarsGeneratorContext
    {
        $viewPath = __DIR__.'/../resources/views';
        $loader = new FilesystemLoader($viewPath);
        $twig = new Environment($loader);
        $twig->addGlobal('generator_version', TarsGenerator::VERSION);
        $config = GeneratorConfig::fromArray([
            'namespace' => 'foo\\bar\\integration',
            'psr4_namespace' => 'foo\\bar',
            'output' => '/tmp/src',
            'flat' => false,
            'enable_openapi' => $enableOpenapi,
            'protocol' => $protocol,
            'strict_type' => $strictType
        ]);
        $this->generateStrategy = new InMemoryGenerateStrategy($twig, $config);

        return new TarsGeneratorContext($this->generateStrategy, false);
    }
}
