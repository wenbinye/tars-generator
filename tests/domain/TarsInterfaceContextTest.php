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
    public function testServantNameIsSplitAtLastDot(): void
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
        $context->setServantName('app.server.HelloObj');

        $this->assertSame('HelloObj', $context->getSimpleServantName());
        $this->assertSame('app.server', $context->getServerName());
        $this->assertSame('app.server.HelloObj', $context->getServantName());
    }

    public function testServantNameWithoutDot(): void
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
        $context->setServantName('HelloObj');

        $this->assertSame('HelloObj', $context->getSimpleServantName());
        $this->assertNull($context->getServerName());
    }
}
