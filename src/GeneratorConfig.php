<?php

declare(strict_types=1);

namespace tars;

use InvalidArgumentException;
use Webmozart\Assert\Assert;

class GeneratorConfig
{
    public const PROTOCOL_TARS = 'tars';
    public const PROTOCOL_JSONRPC = 'jsonrpc';

    public function __construct(
        private readonly string $psr4Namespace,
        private readonly string $psr4Path,
        private readonly bool $flat,
        private readonly string $namespace,
        private readonly bool $enableOpenapi,
        private readonly string $protocol,
        private readonly bool $strictType,
        private readonly bool $usePhpEnum,
        private readonly ?string $defaultValueStrategy,
    ) {
    }

    /**
     * @param array<array-key, mixed> $options
     */
    public static function fromArray(array $options): self
    {
        $protocol = $options['protocol'] ?? self::PROTOCOL_TARS;
        Assert::string($protocol);
        if (!in_array($protocol, [self::PROTOCOL_TARS, self::PROTOCOL_JSONRPC], true)) {
            throw new InvalidArgumentException(sprintf('Invalid protocol %s', $protocol));
        }

        $psr4Namespace = $options['psr4_namespace'] ?? null;
        Assert::string($psr4Namespace);
        $psr4Path = $options['output'] ?? null;
        Assert::string($psr4Path);
        $namespace = $options['namespace'] ?? $psr4Namespace;
        Assert::string($namespace);
        $flat = $options['flat'] ?? false;
        Assert::boolean($flat);
        $enableOpenapi = $options['enable_openapi'] ?? false;
        Assert::boolean($enableOpenapi);
        $strictType = $options['strict_type'] ?? true;
        Assert::boolean($strictType);
        $usePhpEnum = $options['use_php_enum'] ?? true;
        Assert::boolean($usePhpEnum);
        $defaultValueStrategy = $options['default_value_strategy'] ?? null;
        Assert::nullOrString($defaultValueStrategy);

        return new self(
            psr4Namespace: $psr4Namespace,
            psr4Path: $psr4Path,
            flat: $flat,
            namespace: $namespace,
            enableOpenapi: $enableOpenapi,
            protocol: $protocol,
            strictType: $strictType,
            usePhpEnum: $usePhpEnum,
            defaultValueStrategy: $defaultValueStrategy,
        );
    }

    /**
     * @return string
     */
    public function getPsr4Namespace(): string
    {
        return $this->psr4Namespace;
    }

    /**
     * @return string
     */
    public function getPsr4Path(): string
    {
        return $this->psr4Path;
    }

    /**
     * @return bool
     */
    public function isFlat(): bool
    {
        return $this->flat;
    }

    /**
     * @return string
     */
    public function getNamespace(): string
    {
        return $this->namespace;
    }

    /**
     * @return bool
     */
    public function isEnableOpenapi(): bool
    {
        return $this->enableOpenapi;
    }

    /**
     * @return bool
     */
    public function isStrictType(): bool
    {
        return $this->strictType;
    }

    /**
     * @return bool
     */
    public function isUsePhpEnum(): bool
    {
        return $this->usePhpEnum;
    }

    /**
     * @return string
     */
    public function getProtocol(): string
    {
        return $this->protocol;
    }

    /**
     * @return string|null
     */
    public function getDefaultValueStrategy(): ?string
    {
        return $this->defaultValueStrategy;
    }
}
