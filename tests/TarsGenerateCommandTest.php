<?php

declare(strict_types=1);

namespace tars;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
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

    public function testNestedIncludeDefinitionsAreGenerated(): void
    {
        mkdir($this->projectDir.'/tars/servant/includes/sub', 0777, true);
        file_put_contents(
            $this->projectDir.'/tars/servant/includes/c.tars',
            "#include \"sub/base.tars\"\nmodule Order\n{\n    struct Line\n    {\n        0 require User user;\n    };\n};\n"
        );
        file_put_contents(
            $this->projectDir.'/tars/servant/includes/sub/base.tars',
            "module Base\n{\n    struct User\n    {\n        0 require int id;\n    };\n};\n"
        );

        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertFileExists($this->projectDir.'/src/Servant/Line.php');
        $this->assertFileExists($this->projectDir.'/src/Servant/User.php');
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

    public function testInvalidTarsPathOfOneTypeDoesNotBlockOtherTypes(): void
    {
        $this->writeRawConfig([
            'client' => ['tars_path' => 'tars/typo', 'namespace' => 'App\\Client', 'psr4_namespace' => 'App', 'output' => 'src/'],
            'servant' => ['tars_path' => 'tars/servant', 'namespace' => 'App\\Servant', 'psr4_namespace' => 'App', 'output' => 'src/'],
        ]);

        try {
            (new CommandTester(new TarsGenerateCommand()))->execute([]);
            $this->fail('A configured tars_path that does not exist should be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tars/typo', $e->getMessage());
        }

        $this->assertFileExists($this->projectDir.'/src/Servant/HelloServant.php');
    }

    public function testFileWithTarsInNameButNotTarsExtensionIsIgnored(): void
    {
        file_put_contents($this->projectDir.'/tars/servant/notes.tars.txt', "not a tars file\n");

        $exitCode = (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertFileExists($this->projectDir.'/src/Servant/HelloServant.php');
    }

    public function testEachServantConfigMergesItsOwnIncludes(): void
    {
        mkdir($this->projectDir.'/tars/second/includes', 0777, true);
        file_put_contents(
            $this->projectDir.'/tars/second/Hi.tars',
            "module Hi\n{\n    interface Hi\n    {\n        string ping();\n    };\n};\n"
        );
        file_put_contents($this->projectDir.'/tars/second/includes/x.tars', "module N\n{\n    const int B = 2;\n};\n");
        $this->writeRawConfig([
            'servant' => [
                ['tars_path' => 'tars/servant', 'namespace' => 'App\\First', 'psr4_namespace' => 'App', 'output' => 'src/'],
                ['tars_path' => 'tars/second', 'namespace' => 'App\\Second', 'psr4_namespace' => 'App', 'output' => 'src/'],
            ],
        ]);

        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertStringContainsString('public const A = 1;', (string) file_get_contents($this->projectDir.'/src/First/Constants.php'));
        $this->assertStringContainsString('public const B = 2;', (string) file_get_contents($this->projectDir.'/src/Second/Constants.php'));
    }

    public function testAbsoluteTarsPathMergesIncludes(): void
    {
        $this->writeConfig($this->projectDir.'/tars/servant');

        (new CommandTester(new TarsGenerateCommand()))->execute([]);

        $this->assertFileExists($this->projectDir.'/tars/servant/.generated/M.tars');
        $this->assertStringContainsString('public const A = 1;', (string) file_get_contents($this->projectDir.'/src/Servant/Constants.php'));
    }

    public function testStaleMergedFileIsRemovedWhenCacheIsReset(): void
    {
        $tester = new CommandTester(new TarsGenerateCommand());
        $tester->execute([]);
        $this->assertFileExists($this->projectDir.'/tars/servant/.generated/M.tars');

        // includes 换成另一个模块，并清空缓存（生成器升级、配置变更都会使缓存整体失效）
        unlink($this->projectDir.'/tars/servant/includes/a.tars');
        unlink($this->projectDir.'/tars/servant/includes/b.tars');
        file_put_contents($this->projectDir.'/tars/servant/includes/c.tars', "module Other\n{\n    const int C = 3;\n};\n");
        unlink($this->projectDir.'/.tars-gen.cache');

        $tester->execute([]);

        $this->assertFileDoesNotExist($this->projectDir.'/tars/servant/.generated/M.tars');
        $this->assertFileExists($this->projectDir.'/tars/servant/.generated/Other.tars');
    }

    public function testTypesSharingTarsPathAreBothGenerated(): void
    {
        $this->writeRawConfig([
            'client' => ['tars_path' => 'tars/servant', 'namespace' => 'App\\Client', 'psr4_namespace' => 'App', 'output' => 'src/'],
            'servant' => ['tars_path' => 'tars/servant', 'namespace' => 'App\\Servant', 'psr4_namespace' => 'App', 'output' => 'src/'],
        ]);

        $tester = new CommandTester(new TarsGenerateCommand());
        $tester->execute([]);
        $tester->execute([]);

        $this->assertFileExists($this->projectDir.'/src/Client/Hello/HelloServant.php');
        $this->assertFileExists($this->projectDir.'/src/Servant/HelloServant.php');
    }

    public function testTemplateChangeInvalidatesCache(): void
    {
        $views = $this->projectDir.'/views';
        $this->copyDir(realpath(__DIR__.'/../resources/views'), $views);
        $command = new class extends TarsGenerateCommand {
            public string $customViewsPath = '';

            protected function viewsPath(): string
            {
                return $this->customViewsPath;
            }
        };
        $command->customViewsPath = $views;
        $tester = new CommandTester($command);
        $verbose = ['verbosity' => OutputInterface::VERBOSITY_VERY_VERBOSE];

        $tester->execute([], $verbose);
        // 模板未变时第二次运行全部命中缓存
        $tester->execute([], $verbose);
        $this->assertStringNotContainsString('Processing', $tester->getDisplay());

        file_put_contents($views.'/tars/interface.twig', PHP_EOL.'{# TEMPLATE_CHANGED #}', FILE_APPEND);
        $tester->execute([], $verbose);

        $this->assertStringContainsString('Processing', $tester->getDisplay());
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

    /**
     * @param string|false $source
     */
    private function copyDir($source, string $target): void
    {
        $this->assertIsString($source);
        mkdir($target, 0777, true);
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        ) as $item) {
            $path = $target.substr($item->getPathname(), strlen($source));
            $item->isDir() ? mkdir($path) : copy($item->getPathname(), $path);
        }
    }

    private function writeConfig(string $tarsPath): void
    {
        $this->writeRawConfig([
            'servant' => [
                'tars_path' => $tarsPath,
                'namespace' => 'App\\Servant',
                'psr4_namespace' => 'App',
                'output' => 'src/',
            ],
        ]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function writeRawConfig(array $config): void
    {
        file_put_contents($this->projectDir.'/tars/config.json', json_encode($config, JSON_THROW_ON_ERROR));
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
