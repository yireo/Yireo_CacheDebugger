<?php

declare(strict_types=1);

namespace Yireo\CacheDebugger\Test\Integration\Console\Command;

use Magento\Framework\App\Cache\Frontend\Pool;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CacheDebugger\Console\Command\ListEntriesByTag;

class ListEntriesByTagTest extends TestCase
{
    private const TAG = 'YIREO_CACHEDEBUGGER_TEST';

    private const CLEANING_MODE_MATCHING_ANY_TAG = 'matchingAnyTag';

    private CacheInterface $cache;

    protected function setUp(): void
    {
        $this->cache = Bootstrap::getObjectManager()->get(CacheInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (Bootstrap::getObjectManager()->get(Pool::class) as $cacheFrontend) {
            $cacheFrontend->getLowLevelFrontend()->clean(self::CLEANING_MODE_MATCHING_ANY_TAG, [self::TAG]);
        }
    }

    public function testEntriesCleanedByTagAreNotListed(): void
    {
        $this->cache->save('foo', 'yireo_cachedebugger_test_1', [self::TAG]);
        $this->cache->clean([self::TAG]);

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testCommandIsRegistered(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands['yireo_cachedebugger_list_entries_by_tag'] ?? null;

        $this->assertInstanceOf(ListEntriesByTag::class, $command);
        $this->assertSame('cache:debug:list-by-tag', $command->getName());
    }

    public function testCacheFrontendPoolIsLazyLoaded(): void
    {
        $command = Bootstrap::getObjectManager()->create(ListEntriesByTag::class);
        $property = new ReflectionProperty(ListEntriesByTag::class, 'cacheFrontendPool');

        $this->assertInstanceOf(Pool\Proxy::class, $property->getValue($command));
    }

    public function testListsEntriesMatchingTagCaseInsensitive(): void
    {
        $this->cache->save('foo', 'yireo_cachedebugger_test_1', [self::TAG]);

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => strtolower(self::TAG)]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(['YIREO_CACHEDEBUGGER_TEST_1'], $this->getLines($commandTester));
    }

    public function testListsFullPageCacheEntries(): void
    {
        $this->getPageCacheFrontend()->save('foo', 'yireo_cachedebugger_test_page', [self::TAG]);
        $this->assertFalse($this->cache->load('yireo_cachedebugger_test_page'));

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(['YIREO_CACHEDEBUGGER_TEST_PAGE'], $this->getLines($commandTester));
    }

    public function testListsEntriesOfDefaultAndFullPageCache(): void
    {
        $this->cache->save('foo', 'yireo_cachedebugger_test_1', [self::TAG]);
        $this->getPageCacheFrontend()->save('foo', 'yireo_cachedebugger_test_page', [self::TAG]);

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $lines = $this->getLines($commandTester);
        sort($lines);
        $this->assertSame(['YIREO_CACHEDEBUGGER_TEST_1', 'YIREO_CACHEDEBUGGER_TEST_PAGE'], $lines);
    }

    public function testUnknownTagGivesEmptyOutput(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG . '_UNKNOWN']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testLimitRestrictsNumberOfEntries(): void
    {
        $this->saveEntries(3);

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG, '--limit' => '1']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertCount(1, $this->getLines($commandTester));
    }

    public function testLimitZeroListsAllEntries(): void
    {
        $this->saveEntries(3);

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG, '--limit' => '0']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertCount(3, $this->getLines($commandTester));
    }

    public function testInvalidTagIsRejected(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => '../../etc/passwd']);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid cache tag', $commandTester->getDisplay());
    }

    public function testInvalidLimitIsRejected(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['tag' => self::TAG, '--limit' => '-1']);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid limit', $commandTester->getDisplay());
    }

    private function saveEntries(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->cache->save('foo', 'yireo_cachedebugger_test_' . $i, [self::TAG]);
        }
    }

    private function getPageCacheFrontend(): FrontendInterface
    {
        return Bootstrap::getObjectManager()->get(Pool::class)->get('page_cache');
    }

    private function getCommandTester(): CommandTester
    {
        $command = Bootstrap::getObjectManager()->create(ListEntriesByTag::class);
        return new CommandTester($command);
    }

    private function getLines(CommandTester $commandTester): array
    {
        return array_values(array_filter(explode(PHP_EOL, trim($commandTester->getDisplay(), " \f\n\r\t\v\x00"))));
    }
}
