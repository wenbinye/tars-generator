<?php

declare(strict_types=1);

namespace tars\domain;

use PHPUnit\Framework\TestCase;
use tars\GeneratorConfig;
use tars\InMemoryGenerateStrategy;
use tars\TarsGeneratorContext;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class TarsInterfaceContextTest extends TestCase
{
    public function testServantNameIsSplitAtFirstDot(): void
    {
        $context = $this->createContext('ErpObj.zhidou-client');

        $this->assertSame('ErpObj', $context->getSimpleServantName());
        $this->assertSame('zhidou-client', $context->getServerName());
        $this->assertSame('ErpObj.zhidou-client', $context->getServantName());
    }

    public function testNamespaceMayContainDots(): void
    {
        $context = $this->createContext('CalculatorObj.demo.winwin');

        $this->assertSame('CalculatorObj', $context->getSimpleServantName());
        $this->assertSame('demo.winwin', $context->getServerName());
    }

    public function testServantNameWithoutDot(): void
    {
        $context = $this->createContext('HelloObj');

        $this->assertSame('HelloObj', $context->getSimpleServantName());
        $this->assertNull($context->getServerName());
    }

    private function createContext(string $servantName): TarsInterfaceContext
    {
        $twig = new Environment(new FilesystemLoader(__DIR__.'/../../resources/views'));
        $config = GeneratorConfig::fromArray([
            'namespace' => 'App\\JsonRpc',
            'psr4_namespace' => 'App',
            'output' => '/tmp/src',
            'flat' => false,
            'protocol' => GeneratorConfig::PROTOCOL_JSONRPC,
        ]);
        $generatorContext = new TarsGeneratorContext(new InMemoryGenerateStrategy($twig, $config), false);

        $context = new TarsInterfaceContext('demo', $generatorContext);
        $context->setServantName($servantName);

        return $context;
    }
}
