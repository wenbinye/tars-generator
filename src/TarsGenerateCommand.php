<?php

declare(strict_types=1);

namespace tars;

use Antlr\Antlr4\Runtime\InputStream;
use Antlr\Antlr4\Runtime\Tree\ParseTreeWalker;
use FilesystemIterator;
use InvalidArgumentException;
use JsonException;
use Psr\Log\LoggerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Webmozart\Assert\Assert;

class TarsGenerateCommand extends Command
{
    private const TARS_FILE_PATH = 'tars';
    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    protected function configure(): void
    {
        $this->setName('tars:generate');
        $this->addOption('protocol', null, InputOption::VALUE_REQUIRED, 'rpc protocol, support tars and jsonrpc', 'tars');
        $this->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'php class namespace');
        $this->addOption('psr4-namespace', null, InputOption::VALUE_REQUIRED, 'PSR-4 namespace prefix (defaults to namespace)');
        $this->addOption('output-path', 'o', InputOption::VALUE_REQUIRED, 'output path');
        $this->addOption('servants', null, InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'servant names');
        $this->addOption('client', null, InputOption::VALUE_NONE, 'generate client class');
        $this->addOption('enable-openapi', null, InputOption::VALUE_NONE, 'generate openapi annotation');
        $this->addOption('strict-type', null, InputOption::VALUE_NONE, 'generate struct with strict type');
        $this->addOption('use-php-enum', null, InputOption::VALUE_NONE, 'generate enum use php enum class');
        $this->addArgument('tars-path', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'tars file path');
    }

    /**
     * @throws JsonException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger = new ConsoleLogger($output);
        if (null !== $input->getOption('namespace')) {
            $this->generateFromArgv($input, $output);
        } else {
            $this->generateFromProject($input, $output);
        }

        return 0;
    }

    private function generateFromArgv(InputInterface $input, OutputInterface $output): void
    {
        $tarsPath = $input->getArgument('tars-path');
        if (null === $tarsPath) {
            throw new InvalidArgumentException('Arguments tars-path is required');
        }
        Assert::isArray($tarsPath);
        $servant = true !== $input->getOption('client');
        $namespace = $input->getOption('namespace');
        $outputPath = $input->getOption('output-path');
        $servants = [];
        $servantOptions = $input->getOption('servants');
        Assert::isArray($servantOptions);
        foreach ($servantOptions as $pair) {
            Assert::string($pair);
            list($name, $servantName) = explode('=', $pair);
            $servants[$name] = $servantName;
        }
        $generatorStrategy = new FileGenerateStrategy($this->createTwig(), GeneratorConfig::fromArray([
            'namespace' => $namespace,
            'psr4_namespace' => $input->getOption('psr4-namespace') ?? $namespace,
            'output' => $outputPath,
            'flat' => $servant,
            'strict_type' => $input->getOption('strict-type'),
            'enable_openapi' => $input->getOption('enable-openapi'),
            'use_php_enum' => $input->getOption('use-php-enum'),
            'protocol' => $input->getOption('protocol'),
        ]));
        $generatorStrategy->setLogger($this->logger);
        $context = new TarsGeneratorContext($generatorStrategy, $servant, $servants);
        foreach ($tarsPath as $path) {
            Assert::string($path);
            $this->generate($context, $path, null);
        }
    }

    /**
     * @throws JsonException
     */
    private function generateFromProject(InputInterface $input, OutputInterface $output): void
    {
        $projectPath = getcwd();
        if (false === $projectPath) {
            throw new RuntimeException('Cannot get current directory');
        }
        if (!file_exists($projectPath.'/composer.json')) {
            throw new RuntimeException('No composer.json find in current directory');
        }
        $content = file_get_contents($projectPath.'/composer.json');
        if (false === $content) {
            throw new RuntimeException('Cannot read composer.json');
        }
        try {
            $composerJson = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("Fail to load $projectPath/composer.json because of ".$e);
        }
        Assert::isArray($composerJson);
        $autoload = $composerJson['autoload'] ?? null;
        Assert::isArray($autoload);
        $psr4Rules = $autoload['psr-4'] ?? null;
        if (!is_array($psr4Rules) || [] === $psr4Rules) {
            throw new RuntimeException('No psr-4 autoload rule in composer.json');
        }

        $psr4NamespaceValue = array_keys($psr4Rules)[0];
        $psr4PathValue = array_values($psr4Rules)[0];
        Assert::string($psr4NamespaceValue);
        Assert::string($psr4PathValue);
        $psr4Namespace = trim($psr4NamespaceValue, '\\');
        $psr4Path = rtrim($psr4PathValue, '/');
        $options = $this->loadConfig($projectPath, $composerJson);

        $cache = new TarsGeneratorCache(
            $projectPath.'/.tars-gen.cache',
            $this->configFingerprint($options, $psr4Namespace, $psr4Path)
        );
        // 合并各 servant 目录下的 includes；合并过的 includes 目录不再作为源文件扫描
        $errors = [];
        $skipDirs = [];
        foreach ($this->configsOfType($options, 'servant') as $servantConfig) {
            $servantPath = $this->resolveTarsPath($servantConfig, 'servant');
            if (!is_dir($servantPath)) {
                continue;
            }
            $skipDirs[] = $this->normalizePath($servantPath.'/includes');
            try {
                $this->mergeServantFiles($servantPath, $cache);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        // 某一类生成失败不应阻断其它类型：逐类收集错误，最后统一抛出
        foreach (['client', 'servant', 'jsonrpc'] as $type) {
            try {
                foreach ($this->configsOfType($options, $type) as $oneConfig) {
                    $this->generateOne($type, $oneConfig, $cache, $psr4Namespace, $psr4Path, $skipDirs);
                }
            } catch (RuntimeException|InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ([] !== $errors) {
            throw new RuntimeException(implode("\n", $errors));
        }
    }

    /**
     * @param string[] $skipDirs 不作为源文件扫描的目录（已合并的 includes 目录）
     * @param string   $target   生成目标标识，同一份 tars 文件给不同目标生成时缓存互不影响
     *
     * @throws JsonException
     */
    private function generate(
        TarsGeneratorContext $context,
        string $path,
        ?TarsGeneratorCache $cache,
        array $skipDirs = [],
        string $target = '',
    ): void {
        if (is_file($path)) {
            $realPath = $this->normalizePath($path);
            if (null !== $cache && $cache->isHit($realPath, $target)) {
                return;
            }
            $this->logger->info("Processing $realPath");
            $strategy = $context->getGenerateStrategy();
            $strategy->resetGeneratedFiles();
            $generator = new TarsGenerator($context->withFile($realPath));
            $generator->generate();
            $cache?->add($realPath, $strategy->getGeneratedFiles(), $target);

            return;
        }
        if (!is_dir($path)) {
            throw new InvalidArgumentException("Directory $path does not exist");
        }
        $dirIterator = new RecursiveDirectoryIterator($path);
        foreach (new RecursiveIteratorIterator($dirIterator) as $fileInfo) {
            Assert::isInstanceOf($fileInfo, SplFileInfo::class);
            if (!$fileInfo->isFile()) {
                continue;
            }
            $file = $fileInfo->getPathname();
            if (!str_ends_with($fileInfo->getFilename(), '.tars')) {
                continue;
            }
            $realPath = $this->normalizePath($file);
            if ($this->isUnder($realPath, $skipDirs)) {
                continue;
            }
            $this->generate($context, $realPath, $cache, $skipDirs, $target);
        }
    }

    /**
     * @param string[] $dirs
     */
    private function isUnder(string $file, array $dirs): bool
    {
        foreach ($dirs as $dir) {
            if (str_starts_with($file, rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $config
     * @param string[]                $skipDirs
     *
     * @throws JsonException
     */
    private function generateOne(
        string $type,
        array $config,
        TarsGeneratorCache $cache,
        string $psr4Namespace,
        string $psr4Path,
        array $skipDirs,
    ): void {
        $servant = 'servant' === $type;
        $path = $this->resolveTarsPath($config, $type);
        if (!is_dir($path)) {
            if (is_string($config['tars_path'] ?? null)) {
                throw new RuntimeException("tars definition file path '$path' for $type does not exist");
            }

            return;
        }
        $namespace = $config['namespace'] ?? null;
        $psr4NamespaceOption = $config['psr4_namespace'] ?? null;
        $config['psr4_namespace'] = is_string($psr4NamespaceOption)
            ? $psr4NamespaceOption
            : (is_string($namespace) ? $namespace : $psr4Namespace);
        $config['namespace'] = is_string($namespace)
            ? $namespace
            : ($psr4Namespace.($servant ? '\\servant' : '\\integration'));
        $output = $config['output'] ?? null;
        $config['output'] = is_string($output) ? $output : $psr4Path;
        $flat = $config['flat'] ?? null;
        $config['flat'] = is_bool($flat) ? $flat : $servant;
        $protocol = $config['protocol'] ?? null;
        $config['protocol'] = is_string($protocol) ? $protocol : ('jsonrpc' === $type ? 'jsonrpc' : 'tars');

        $servants = [];
        $servantConfig = $config['servants'] ?? null;
        if (is_array($servantConfig)) {
            foreach ($servantConfig as $name => $servantName) {
                if (is_string($name) && is_string($servantName)) {
                    $servants[$name] = $servantName;
                }
            }
        }

        $generatorStrategy = new FileGenerateStrategy($this->createTwig(), GeneratorConfig::fromArray($config));
        $generatorStrategy->setLogger($this->logger);
        $context = new TarsGeneratorContext($generatorStrategy, $servant, $servants);
        $this->generate($context, $path, $cache, $skipDirs, md5(json_encode($config, JSON_THROW_ON_ERROR)));
    }

    /**
     * @param array<array-key, mixed> $composerJson
     *
     * @return array<array-key, mixed>
     *
     * @throws JsonException
     */
    private function loadConfig(string $projectPath, array $composerJson): array
    {
        $options = [];
        $configJson = sprintf('%s/%s/config.json', $projectPath, self::TARS_FILE_PATH);
        if (file_exists($configJson)) {
            $content = file_get_contents($configJson);
            Assert::string($content);
            $options = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            Assert::isArray($options);

            return $options;
        }

        // 兼容旧版通过 composer.json extra.tars.generator 配置的方式
        $extra = $composerJson['extra'] ?? null;
        $tarsExtra = is_array($extra) ? ($extra['tars'] ?? null) : null;
        $generatorExtra = is_array($tarsExtra) ? ($tarsExtra['generator'] ?? null) : null;

        return is_array($generatorExtra) ? $generatorExtra : [];
    }

    /**
     * @return Environment
     */
    protected function createTwig(): Environment
    {
        $loader = new FilesystemLoader($this->viewsPath());
        $twig = new Environment($loader);
        $twig->addGlobal('generator_version', TarsGenerator::VERSION);

        return $twig;
    }

    /**
     * 合并 $tarsPath/includes 下的全部 .tars 片段，结果写入 $tarsPath/.generated。
     *
     * $tarsPath 按配置原样使用（相对当前目录或绝对路径均可），与扫描源文件时的路径一致。
     */
    private function mergeServantFiles(string $tarsPath, TarsGeneratorCache $cache): void
    {
        $includePaths = array_map(
            fn (string $file): string => $this->normalizePath($file),
            $this->collectFiles($tarsPath.'/includes', '.tars')
        );
        if ([] === $includePaths) {
            return;
        }

        $scope = 'merge:'.$this->normalizePath($tarsPath);
        $signature = md5(implode('|', $includePaths));
        $cached = $cache->getIncludeSignature($scope) === $signature && $cache->mergedFilesExist($scope);
        if ($cached) {
            foreach ($includePaths as $file) {
                if (!$cache->isHit($file, $scope)) {
                    $cached = false;
                    break;
                }
            }
        }
        if ($cached) {
            return;
        }

        // 逐个解析 include 文件，避免把多个文件的 #include 声明拼接后产生语法错误
        $listener = new TarsMergeListener();
        foreach ($includePaths as $file) {
            $content = file_get_contents($file);
            Assert::string($content);
            [$tree] = TarsFileParser::parse(InputStream::fromString($content), $file);
            ParseTreeWalker::default()->walk($listener, $tree);
        }

        // 合并结果写入独立目录，避免覆盖用户手写的 servant .tars 文件
        $mergedDir = $tarsPath.'/.generated';
        if (!is_dir($mergedDir) && !mkdir($mergedDir, 0777, true) && !is_dir($mergedDir)) {
            throw new RuntimeException("Cannot create directory $mergedDir");
        }
        $mergedFiles = [];
        foreach ($listener->getModules() as $module) {
            $mergedFile = $mergedDir.'/'.$module->getName().'.tars';
            file_put_contents($mergedFile, (string) $module);
            $mergedFiles[] = $mergedFile;
        }

        // 清理不再需要的旧合并文件。以目录现状为准而不是缓存里记录的列表，
        // 这样缓存整体失效（升级、配置变更）后遗留的旧文件也能被清掉
        $mergedNames = array_map(fn (string $file): string => basename($file), $mergedFiles);
        foreach ($this->collectFiles($mergedDir, '.tars') as $existing) {
            if (!in_array(basename($existing), $mergedNames, true)) {
                @unlink($existing);
            }
        }

        foreach ($includePaths as $file) {
            $cache->add($file, [], $scope);
        }
        $cache->addMergedFiles($scope, $mergedFiles);
        $cache->setIncludeSignature($scope, $signature);
    }

    /**
     * 递归收集目录下的文件（目录可能嵌套子目录），可按扩展名过滤。
     *
     * @return string[]
     */
    private function collectFiles(string $dir, ?string $extension = null): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $fileInfo) {
            Assert::isInstanceOf($fileInfo, SplFileInfo::class);
            if (!$fileInfo->isFile()) {
                continue;
            }
            if (null === $extension || str_ends_with($fileInfo->getFilename(), $extension)) {
                $files[] = $fileInfo->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private function configFingerprint(array $options, string $psr4Namespace, string $psr4Path): string
    {
        return md5(json_encode(
            [$options, $psr4Namespace, $psr4Path, $this->codeFingerprint()],
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * 生成器自身（源码与模板）的内容指纹：任一变更都使缓存整体失效，
     * 避免改动生成逻辑或模板后下游项目继续沿用旧产物。
     *
     * @throws JsonException
     */
    private function codeFingerprint(): string
    {
        $hashes = [];
        foreach (['src' => __DIR__, 'views' => $this->viewsPath()] as $name => $dir) {
            foreach ($this->collectFiles($dir) as $file) {
                $relative = str_replace('\\', '/', substr($file, strlen($dir)));
                $hashes[$name.':'.$relative] = (string) md5_file($file);
            }
        }

        return md5(json_encode($hashes, JSON_THROW_ON_ERROR));
    }

    /**
     * 某个类型下的全部配置：支持单个对象和对象数组两种写法，未配置时返回一个空配置。
     *
     * @param array<array-key, mixed> $options
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function configsOfType(array $options, string $type): array
    {
        $typeConfig = $options[$type] ?? [];
        if (!is_array($typeConfig)) {
            return [[]];
        }
        if (!isset($typeConfig[0])) {
            return [$typeConfig];
        }
        $configs = [];
        foreach ($typeConfig as $oneConfig) {
            // 配置写错时直接报错，不要静默跳过
            Assert::isArray($oneConfig);
            $configs[] = $oneConfig;
        }

        return $configs;
    }

    /**
     * 某个类型配置的 tars 目录，未配置时使用默认目录 tars/<type>。
     *
     * @param array<array-key, mixed> $config
     */
    private function resolveTarsPath(array $config, string $type): string
    {
        $configuredPath = $config['tars_path'] ?? null;
        $path = is_string($configuredPath) ? $configuredPath : self::TARS_FILE_PATH.'/'.$type;
        if ($path === $type && !is_dir($path)) {
            $path = self::TARS_FILE_PATH.'/'.$type;
        }

        return $path;
    }

    /**
     * 模板目录。
     */
    protected function viewsPath(): string
    {
        $path = __DIR__.'/../resources/views';

        return false !== ($realPath = realpath($path)) ? $realPath : $path;
    }

    private function normalizePath(string $path): string
    {
        $realPath = realpath($path);

        return false !== $realPath ? $realPath : $path;
    }
}
