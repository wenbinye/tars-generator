<?php

declare(strict_types=1);

namespace tars;

interface GenerateStrategy
{
    public function getConstClassName(): string;

    public function getEnumClassName(string $enumName): string;

    public function getStructClassName(string $structName): string;

    public function getInterfaceClassName(string $interfaceName): string;

    public function getNamespace(string $moduleName): string;

    public function generate(domain\AbstractContext $context): void;

    public function getConfig(): GeneratorConfig;

    /**
     * @return string[] 最近一次 reset 之后生成的产物文件
     */
    public function getGeneratedFiles(): array;

    public function resetGeneratedFiles(): void;
}
