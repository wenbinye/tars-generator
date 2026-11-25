<?php

declare(strict_types=1);

namespace tars;

use PHPUnit\Framework\TestCase;

class TarsGeneratorCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/tars-gen-cache-test-'.uniqid('', true);
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/{,.}*', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($this->dir.'/out');
        @rmdir($this->dir);
    }

    public function testCorruptCacheFileIsIgnored(): void
    {
        $cacheFile = $this->dir.'/.tars-gen.cache';
        file_put_contents($cacheFile, '{broken json');

        $cache = new TarsGeneratorCache($cacheFile);

        $this->assertFalse($cache->isHit($this->dir.'/missing.tars'));
    }

    public function testFingerprintChangeInvalidatesCache(): void
    {
        $tarsFile = $this->dir.'/a.tars';
        file_put_contents($tarsFile, 'module a {};');

        $cache = new TarsGeneratorCache($this->dir.'/.tars-gen.cache', 'config-v1');
        $cache->add($tarsFile);
        $this->assertTrue($cache->isHit($tarsFile));

        $otherCache = new TarsGeneratorCache($this->dir.'/.tars-gen.cache', 'config-v2');
        $this->assertFalse($otherCache->isHit($tarsFile));
    }

    public function testMissingOutputDirInvalidatesCache(): void
    {
        $tarsFile = $this->dir.'/a.tars';
        file_put_contents($tarsFile, 'module a {};');
        $outputDir = $this->dir.'/out';

        $cache = new TarsGeneratorCache($this->dir.'/.tars-gen.cache');
        $cache->setOutputDirs([$outputDir]);
        $cache->add($tarsFile);

        $this->assertFalse($cache->isHit($tarsFile));

        mkdir($outputDir);
        $this->assertTrue($cache->isHit($tarsFile));
    }

    public function testMissingOutputInvalidatesCache(): void
    {
        $tarsFile = $this->dir.'/a.tars';
        file_put_contents($tarsFile, 'module a {};');
        $output = $this->dir.'/out/S.php';
        mkdir($this->dir.'/out');
        file_put_contents($output, '<?php');

        $cache = new TarsGeneratorCache($this->dir.'/.tars-gen.cache');
        $cache->add($tarsFile, [$output]);
        $this->assertTrue($cache->isHit($tarsFile));

        unlink($output);
        $this->assertFalse($cache->isHit($tarsFile));
    }

    public function testMergedFilesMustExist(): void
    {
        $mergedFile = $this->dir.'/M.tars';
        file_put_contents($mergedFile, 'module M {};');

        $cache = new TarsGeneratorCache($this->dir.'/.tars-gen.cache');
        $cache->addMergedFiles([$mergedFile]);
        $this->assertTrue($cache->mergedFilesExist());

        unlink($mergedFile);
        $this->assertFalse($cache->mergedFilesExist());
    }

    public function testIncludeSignatureIsPersisted(): void
    {
        $cacheFile = $this->dir.'/.tars-gen.cache';
        $cache = new TarsGeneratorCache($cacheFile);
        $cache->setIncludeSignature('include-signature');

        $reloaded = new TarsGeneratorCache($cacheFile);
        $this->assertSame('include-signature', $reloaded->getIncludeSignature());
    }
}
