<?php

declare(strict_types=1);

namespace tars\domain;

use PHPUnit\Framework\TestCase;

class TarsPrimitiveTypeTest extends TestCase
{
    public function testByteHasDefaultValue(): void
    {
        $type = new TarsPrimitiveType('byte');

        $this->assertSame('int', $type->getDeclarationType());
        $this->assertSame('0', $type->getDefaultValue());
    }

    public function testOpenapiFloatAndDoubleAreNotSwapped(): void
    {
        $float = (new TarsPrimitiveType('float'))->getOpenapiDeclaration();
        $double = (new TarsPrimitiveType('double'))->getOpenapiDeclaration();

        $this->assertStringContainsString('format: "float"', $float);
        $this->assertStringContainsString('format: "double"', $double);
    }
}
