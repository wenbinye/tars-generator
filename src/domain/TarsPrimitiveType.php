<?php

declare(strict_types=1);

namespace tars\domain;

use InvalidArgumentException;
use tars\parse\Context\PrimitiveTypeContext;

class TarsPrimitiveType implements TarsType
{
    private const TYPE_MAP = [
        'void' => 'void',
        'bool' => 'bool',
        'byte' => 'int',
        'short' => 'int',
        'int' => 'int',
        'long' => 'int',
        'float' => 'float',
        'double' => 'float',
        'string' => 'string',
    ];

    private const OPENAPI_TYPE = [
        'bool' => 'type: "boolean"',
        'byte' => 'type: "string", format: "byte"',
        'int' => 'type: "integer", format: "int32"',
        'short' => 'type: "integer", format: "int32"',
        'long' => 'type: "integer", format: "int64"',
        'double' => 'type: "number", format: "double"',
        'float' => 'type: "number", format: "float"',
        'string' => 'type: "string"',
    ];

    private const DEFAULT_VALUE = [
        'bool' => 'false',
        'byte' => '0',
        'int' => '0',
        'short' => '0',
        'long' => '0',
        'double' => '0',
        'float' => '0',
        'string' => "''",
    ];

    public function __construct(private readonly string $name)
    {
    }

    public function __toString(): string
    {
        return self::TYPE_MAP[$this->name] ?? $this->name;
    }

    public static function create(PrimitiveTypeContext $type): self
    {
        $types = [
            'void' => $type->voidType(),
            'bool' => $type->boolType(),
            'byte' => $type->byteType(),
            'short' => $type->shortType(),
            'int' => $type->intType(),
            'long' => $type->longType(),
            'float' => $type->floatType(),
            'double' => $type->doubleType(),
            'string' => $type->stringType(),
        ];
        foreach ($types as $typeName => $typeContext) {
            if (null !== $typeContext) {
                return new self($typeName);
            }
        }
        throw new InvalidArgumentException('unknown primitive type');
    }

    public function getTarsType(): string
    {
        return $this->name;
    }

    public function getDeclarationType(): ?string
    {
        return (string) $this;
    }

    public function getDocBlockType(): ?string
    {
        return $this->getDeclarationType();
    }

    public function getOpenapiDeclaration(): string
    {
        return self::OPENAPI_TYPE[$this->name] ?? '';
    }

    public function getDefaultValue(): ?string
    {
        return self::DEFAULT_VALUE[$this->name] ?? null;
    }
}
