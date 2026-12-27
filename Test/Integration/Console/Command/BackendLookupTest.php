<?php

declare(strict_types=1);

namespace Yireo\CacheDebugger\Test\Integration\Console\Command;

use Magento\Framework\App\Cache\Frontend\Factory;
use Magento\Framework\App\Cache\Frontend\Pool;
use Magento\Framework\App\DeploymentConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CacheDebugger\Console\Command\ListEntriesByTag;

class BackendLookupTest extends TestCase
{
    public function testFilesystem(): void
    {
        $this->assertCompleteLookup(['backend' => 'file']);
    }

    public function testRedis(): void
    {
        $this->assertNetworkBackend('redis', 'CACHE_DEBUGGER_REDIS_HOST');
    }

    public function testValkey(): void
    {
        $this->assertNetworkBackend('valkey', 'CACHE_DEBUGGER_VALKEY_HOST');
    }

    public function testGenericSymfonyBackendDoesNotReportAnEmptySuccess(): void
    {
        if (!class_exists('Magento\Framework\Cache\Frontend\Adapter\Symfony\LowLevelFrontend')) {
            $this->markTestSkipped('Magento uses the legacy cache frontend.');
        }

        $pool = $this->getPool(['backend' => 'apcu']);
        $tester = new CommandTester(new ListEntriesByTag($pool));
        $tester->execute(['tag' => 'CACHEDEBUGGER_UNKNOWN'], ['capture_stderr_separately' => true]);
        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertSame('', $tester->getDisplay());
        $this->assertStringContainsString('does not support tag lookup', $tester->getErrorOutput());
    }

    private function assertNetworkBackend(string $backend, string $hostVariable): void
    {
        $host = getenv($hostVariable);
        if ($host === false || $host === '') {
            $this->markTestSkipped($hostVariable . ' is not configured for this test run.');
        }

        if (!class_exists('Magento\Framework\Cache\Frontend\Adapter\Symfony\LowLevelFrontend')) {
            $backend = $backend === 'valkey' && class_exists('Magento\Framework\Cache\Backend\Valkey')
                ? 'Magento\Framework\Cache\Backend\Valkey' : 'Magento\Framework\Cache\Backend\Redis';
        }

        $this->assertCompleteLookup([
            'backend' => $backend,
            'backend_options' => ['server' => $host, 'port' => 6379, 'compress_data' => 0],
        ]);
    }

    private function assertCompleteLookup(array $options): void
    {
        $tag = strtoupper(uniqid('CACHEDEBUGGER_MATRIX_'));
        $pool = $this->getPool($options);
        $default = $pool->get('default');
        $pageCache = $pool->get('page_cache');
        $defaultId = $tag . '_DEFAULT';
        $pageId = $tag . '_PAGE';
        $sharedId = $tag . '_SHARED';
        $removedId = $tag . '_REMOVED';
        $untaggedId = $tag . '_UNTAGGED';
        try {
            $this->assertTrue($default->save('default', $defaultId, [$tag]));
            $this->assertTrue($pageCache->save('page', $pageId, [$tag]));
            $this->assertTrue($default->save('shared', $sharedId, [$tag]));
            $this->assertTrue($pageCache->save('shared', $sharedId, [$tag]));
            $this->assertTrue($default->save('removed', $removedId, [$tag]));
            $this->assertTrue($default->save('untagged', $untaggedId, []));
            $this->assertTrue($default->remove($removedId));

            $tester = new CommandTester(new ListEntriesByTag($pool));
            $this->assertSame(Command::SUCCESS, $tester->execute(['tag' => strtolower($tag)]), $tester->getDisplay());
            $entries = preg_split('/\R/', rtrim($tester->getDisplay(), "\r\n"));
            $this->assertEqualsCanonicalizing([$defaultId, $pageId, $sharedId], $entries);

            $this->assertSame(Command::SUCCESS, $tester->execute(['tag' => $tag, '--limit' => '1']));
            $this->assertContains(rtrim($tester->getDisplay(), "\r\n"), [$defaultId, $pageId, $sharedId]);

            $this->assertSame(Command::SUCCESS, $tester->execute(['tag' => $tag . '_UNKNOWN']));
            $this->assertSame('', $tester->getDisplay());
        } finally {
            foreach ([$defaultId, $sharedId, $removedId, $untaggedId] as $entry) {
                $default->remove($entry);
            }
            foreach ([$pageId, $sharedId] as $entry) {
                $pageCache->remove($entry);
            }
        }
    }

    private function getPool(array $options): Pool
    {
        $factory = Bootstrap::getObjectManager()->get(Factory::class);
        $prefix = uniqid('cd');

        return new Pool($this->createStub(DeploymentConfig::class), $factory, [
            'default' => ['id_prefix' => $prefix . 'd_'] + $options,
            'page_cache' => ['id_prefix' => $prefix . 'p_'] + $options,
        ]);
    }
}
