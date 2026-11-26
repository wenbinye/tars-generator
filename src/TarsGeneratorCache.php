<?php

declare(strict_types=1);

namespace tars;

use JsonException;

class TarsGeneratorCache
{
    private const VERSION = TarsGenerator::VERSION.'#1738600ba43a1c4349e5c3553425cf89dd05d5ec';

    /**
     * @var array<string, mixed>
     */
    private array $cache;

    /**
     * @var string[]
     */
    private array $outputDirs = [];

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
     * @param string[] $dirs 生成产物所在目录，任一目录不存在时视为缓存未命中
     */
    public function setOutputDirs(array $dirs): void
    {
        $this->outputDirs = $dirs;
    }

    public function isHit(string $file): bool
    {
        foreach ($this->outputDirs as $dir) {
            if (!is_dir($dir)) {
                return false;
            }
        }
        $hashes = $this->cache['hashes'] ?? [];
        $hash = is_array($hashes) ? ($hashes[$file] ?? null) : null;
        if (!is_string($hash) || $hash !== $this->hash($file)) {
            return false;
        }
        $allOutputs = $this->cache['outputs'] ?? [];
        $outputs = is_array($allOutputs) ? ($allOutputs[$file] ?? []) : [];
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
     */
    public function add(string $file, array $outputs = []): void
    {
        $hashes = $this->cache['hashes'] ?? [];
        if (!is_array($hashes)) {
            $hashes = [];
        }
        $hashes[$file] = $this->hash($file);
        $this->cache['hashes'] = $hashes;

        $allOutputs = $this->cache['outputs'] ?? [];
        if (!is_array($allOutputs)) {
            $allOutputs = [];
        }
        $existing = $allOutputs[$file] ?? [];
        $existing = is_array($existing) ? array_values(array_filter($existing, 'is_string')) : [];
        $allOutputs[$file] = array_values(array_unique(array_merge($existing, $outputs)));
        $this->cache['outputs'] = $allOutputs;
        $this->save();
    }

    /**
     * @param string[] $files
     */
    public function addMergedFiles(array $files): void
    {
        $this->cache['merged'] = $files;
        $this->save();
    }

    public function setIncludeSignature(string $signature): void
    {
        $this->cache['includes'] = $signature;
        $this->save();
    }

    public function getIncludeSignature(): ?string
    {
        $signature = $this->cache['includes'] ?? null;

        return is_string($signature) ? $signature : null;
    }

    /**
     * @return string[]
     */
    public function getMergedFiles(): array
    {
        $files = $this->cache['merged'] ?? [];

        return is_array($files) ? array_values(array_filter($files, 'is_string')) : [];
    }

    public function mergedFilesExist(): bool
    {
        foreach ($this->getMergedFiles() as $file) {
            if (!is_file($file)) {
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

    private function hash(string $file): string
    {
        return is_readable($file) ? (string) md5_file($file) : '';
    }
}
