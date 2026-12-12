<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The Genesis service providers implement Pimple's ServiceProviderInterface. StreamsServiceProvider used the
 * Toolbox interface that extends it, the only one that did.
 */
final class ServiceProvidersTest extends TestCase
{
    public function testOneServiceProviderInterface(): void
    {
        $root = \dirname(__DIR__, 2);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        $providers = 0;
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) \file_get_contents($file->getPathname());
            self::assertStringNotContainsString('DazzleSoftware\\Toolbox\\DI\\ServiceProviderInterface', $source, $file->getPathname());
            if (\str_contains($source, 'implements ServiceProviderInterface')) {
                self::assertStringContainsString('use Pimple\\ServiceProviderInterface;', $source, $file->getPathname());
                $providers++;
            }
        }
        self::assertGreaterThanOrEqual(4, $providers);
    }
}
