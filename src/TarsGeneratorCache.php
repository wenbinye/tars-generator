<?php

declare(strict_types=1);

namespace tars;

use JsonException;

class TarsGeneratorCache
{
    /**
     * 生成逻辑与模板的变更由调用方通过 $fingerprint 传入（见 TarsGenerateCommand::codeFingerprint）。
     */
    private const VERSION = TarsGenerator::VERSION;

    /**
     * @var array<string, mixed>
     */
    private array $cache;

    private readonly string $version;

    /**
     * @param string $cacheFile
     * @param string $fingerprint 配置指纹，配置变化时使缓存整体失效
     */
    public function __construct(private readonly string $cacheFile, string $fingerprint = '')
    {
        $this->version = self::VERSION.('' === $fingerprint ? '' : '#'.$fingerprint);
        $this->cache = $this->load();
        if (($this->cache['version'] ?? null) !== $this->version) {
            $this->cache = ['version' => $this->version];
        }
    }

    /**
     * @param string $target 生成目标（namespace/output/protocol 等），不同目标的缓存互不影响
     */
    public function isHit(string $file, string $target = ''): bool
    {
        $key = $this->key($target, $file);
        $hashes = $this->cache['hashes'] ?? [];
        $hash = is_array($hashes) ? ($hashes[$key] ?? null) : null;
        if (!is_string($hash) || $hash !== $this->hash($file)) {
            return false;
        }
        $allOutputs = $this->cache['outputs'] ?? [];
        $outputs = is_array($allOutputs) ? ($allOutputs[$key] ?? []) : [];
        if (is_array($outputs)) {
            foreach ($outputs as $output) {
                if (is_string($output) && !is_file($output)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param string[] $outputs 该源文件生成的产物，产物缺失时缓存视为未命中
     * @param string   $target  生成目标，不同目标的缓存互不影响
     */
    public function add(string $file, array $outputs = [], string $target = ''): void
    {
        $key = $this->key($target, $file);
        $hashes = $this->cache['hashes'] ?? [];
        if (!is_array($hashes)) {
            $hashes = [];
        }
        $hashes[$key] = $this->hash($file);
        $this->cache['hashes'] = $hashes;

        $allOutputs = $this->cache['outputs'] ?? [];
        if (!is_array($allOutputs)) {
            $allOutputs = [];
        }
        // 产物列表按本次生成结果覆盖，避免已删除的产物永久留在缓存里
        $allOutputs[$key] = array_values(array_filter($outputs, 'is_string'));
        $this->cache['outputs'] = $allOutputs;
        $this->save();
    }

    /**
     * @param string[] $files
     * @param string   $scope 合并目录的标识，通常是 tars 目录路径
     */
    public function addMergedFiles(string $scope, array $files): void
    {
        $merged = $this->cache['merged'] ?? [];
        if (!is_array($merged)) {
            $merged = [];
        }
        $merged[$scope] = $files;
        $this->cache['merged'] = $merged;
        $this->save();
    }

    public function setIncludeSignature(string $scope, string $signature): void
    {
        $includes = $this->cache['includes'] ?? [];
        if (!is_array($includes)) {
            $includes = [];
        }
        $includes[$scope] = $signature;
        $this->cache['includes'] = $includes;
        $this->save();
    }

    public function getIncludeSignature(string $scope): ?string
    {
        $includes = $this->cache['includes'] ?? [];
        $signature = is_array($includes) ? ($includes[$scope] ?? null) : null;

        return is_string($signature) ? $signature : null;
    }

    public function mergedFilesExist(string $scope): bool
    {
        $merged = $this->cache['merged'] ?? [];
        $files = is_array($merged) ? ($merged[$scope] ?? null) : null;
        if (!is_array($files) || [] === $files) {
            return false;
        }
        foreach ($files as $file) {
            if (!is_string($file) || !is_file($file)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        if (!is_readable($this->cacheFile)) {
            return [];
        }
        $json = file_get_contents($this->cacheFile);
        if (false === $json) {
            return [];
        }
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function save(): void
    {
        try {
            $json = json_encode($this->cache, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return;
        }
        $tmp = $this->cacheFile.'.'.getmypid().'.tmp';
        if (false === file_put_contents($tmp, $json)) {
            return;
        }
        if (!rename($tmp, $this->cacheFile)) {
            @unlink($tmp);
        }
    }

    private function key(string $target, string $file): string
    {
        return '' === $target ? $file : $target."\0".$file;
    }

    private function hash(string $file): string
    {
        return is_readable($file) ? (string) md5_file($file) : '';
    }
}
