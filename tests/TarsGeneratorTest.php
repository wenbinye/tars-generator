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
