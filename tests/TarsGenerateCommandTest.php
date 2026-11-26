<?php

declare(strict_types=1);

namespace tars;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * project 模式（tars/config.json）的集成测试：include 合并、缓存、目录扫描。
 */
class TarsGenerateCommandTest extends TestCase
{
    private string $projectDir;

    private string $originalCwd;

    protected function setUp(): void
    {
        $this->originalCwd = (string) getcwd();
        $this->projectDir = sys_get_temp_dir().'/tars-gen-project-test-'.uniqid('', true);
        mkdir($this->projectDir.'/tars/servant/includes', 0777, true);
        file_put_contents($this->projectDir.'/composer.json', json_encode([
            'autoload' => ['psr-4' => ['App\\' => 'src/']],
        ], JSON_THROW_ON_ERROR));
        $this->writeConfig('tars/servant');
        file_put_contents($this->projectDir.'/tars/servant/Hello.tars', <<<'TARS'
module Hello
{
    interface Hello
    {
        string ping();
    };
};
TARS);
        file_put_contents($this->projectDir.'/tars/servant/includes/a.tars', "#include \"base.tars\"\nmodule M\n{\n    const int A = 1;\n};\n");
        file_put_contents($this->projectDir.'/tars/servant/includes/b.tars', "#include \"base.tars\"\nmodule M\n{\n    const int B = 2;\n};\n");
        chdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        chdir($this->originalCwd);
        $this->removeDir($this->projectDir);
    }

    public function testMergesIncludesWithoutOverwritingUserFiles(): void
    {
        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $userFile = $this->projectDir.'/tars/servant/Hello.tars';
        $this->assertStringContainsString('interface Hello', (string) file_get_contents($userFile));
        $this->assertFileExists($this->projectDir.'/tars/servant/.generated/M.tars');

        // 合并后的常量同时包含 A、B（includes 片段没有被当成独立源文件互相覆盖）
        $constants = (string) file_get_contents($this->projectDir.'/src/Servant/Constants.php');
        $this->assertStringContainsString('public const A = 1;', $constants);
        $this->assertStringContainsString('public const B = 2;', $constants);
        $this->assertFileExists($this->projectDir.'/src/Servant/HelloServant.php');
    }

    public function testRegeneratesOnlyMissingOutput(): void
    {
        $tester = new CommandTester(new TarsGenerateCommand());
        $tester->execute([]);

        $constants = $this->projectDir.'/src/Servant/Constants.php';
        $servant = $this->projectDir.'/src/Servant/HelloServant.php';
        // 标记已有产物：缓存命中时不应被重写
        file_put_contents($constants, '// cache-marker'.PHP_EOL, FILE_APPEND);
        unlink($servant);

        $tester->execute([]);

        $this->assertStringContainsString('// cache-marker', (string) file_get_contents($constants));
        $this->assertFileExists($servant);
    }

    public function testIncludeAfterModuleIsAccepted(): void
    {
        file_put_contents(
            $this->projectDir.'/tars/servant/includes/c.tars',
            "#include \"base.tars\"\nmodule M\n{\n    const int C = 3;\n};\n#include \"other.tars\"\n"
        );

        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertStringContainsString('public const C = 3;', (string) file_get_contents($this->projectDir.'/src/Servant/Constants.php'));
    }

    public function testUsesConfiguredServantPathForIncludes(): void
    {
        mkdir($this->projectDir.'/defs/includes', 0777, true);
        $this->writeConfig('defs');
        file_put_contents($this->projectDir.'/defs/S.tars', "module demo\n{\n    struct S\n    {\n        0 require int id;\n    };\n};\n");
        file_put_contents($this->projectDir.'/defs/includes/a.tars', "#include \"base.tars\"\nmodule M\n{\n    const int A = 1;\n};\n");

        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertFileExists($this->projectDir.'/defs/.generated/M.tars');
        $this->assertStringContainsString('public const A = 1;', (string) file_get_contents($this->projectDir.'/src/Servant/Constants.php'));
    }

    public function testMissingConfiguredTarsPathFails(): void
    {
        $this->writeConfig('tars/not-exists');

        $this->expectException(RuntimeException::class);
        (new CommandTester(new TarsGenerateCommand()))->execute([]);
    }

    public function testSyntaxErrorInIncludeReportsPosition(): void
    {
        file_put_contents($this->projectDir.'/tars/servant/includes/broken.tars', "module {\n");

        try {
            (new CommandTester(new TarsGenerateCommand()))->execute([]);
            $this->fail('A broken include file should be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('broken.tars: line 1:', $e->getMessage());
        }
    }

    private function writeConfig(string $tarsPath): void
    {
        file_put_contents($this->projectDir.'/tars/config.json', json_encode([
            'servant' => [
                'tars_path' => $tarsPath,
                'namespace' => 'App\\Servant',
                'psr4_namespace' => 'App',
                'output' => 'src/',
            ],
        ], JSON_THROW_ON_ERROR));
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
