<?php

declare(strict_types=1);

namespace Yireo\CacheDebugger\Test\Unit\Console\Command;

use Exception;
use Magento\Framework\App\Cache\Frontend\Factory;
use Magento\Framework\App\Cache\Frontend\Pool;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Cache\Core;
use Magento\Framework\Cache\FrontendInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CacheDebugger\Console\Command\ListEntriesByTag;

class ListEntriesByTagTest extends TestCase
{
    public function testConfiguration(): void
    {
        $command = new ListEntriesByTag($this->createMock(Pool::class));

        $this->assertSame('cache:debug:list-by-tag', $command->getName());
        $this->assertSame('List caching entries by tag', $command->getDescription());

        $definition = $command->getDefinition();
        $this->assertTrue($definition->getArgument('tag')->isRequired());

        $limitOption = $definition->getOption('limit');
        $this->assertSame('l', $limitOption->getShortcut());
        $this->assertTrue($limitOption->isValueRequired());
        $this->assertSame('0', $limitOption->getDefault());
    }

    public function testMissingTagThrowsException(): void
    {
        $commandTester = new CommandTester(new ListEntriesByTag($this->createMock(Pool::class)));

        $this->expectException(RuntimeException::class);
        $commandTester->execute([]);
    }

    /**
     * @dataProvider getInvalidTags
     */
    #[DataProvider('getInvalidTags')]
    public function testInvalidTagIsRejected(string $tag): void
    {
        $cacheFrontendPool = $this->createMock(Pool::class);
        $cacheFrontendPool->expects($this->never())->method('rewind');

        $commandTester = new CommandTester(new ListEntriesByTag($cacheFrontendPool));
        $commandTester->execute(['tag' => $tag]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid cache tag', $commandTester->getDisplay());
    }

    public static function getInvalidTags(): array
    {
        return [
            ['../../etc/passwd'],
            ['internal-foo'],
            ['foo bar'],
            ["foo\nbar"],
            ['<info>foo</info>'],
            [''],
        ];
    }

    /**
     * @dataProvider getInvalidLimits
     */
    #[DataProvider('getInvalidLimits')]
    public function testInvalidLimitIsRejected(string $limit): void
    {
        $cacheFrontendPool = $this->createMock(Pool::class);
        $cacheFrontendPool->expects($this->never())->method('rewind');

        $commandTester = new CommandTester(new ListEntriesByTag($cacheFrontendPool));
        $commandTester->execute(['tag' => 'foo', '--limit' => $limit]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid limit', $commandTester->getDisplay());
    }

    public static function getInvalidLimits(): array
    {
        return [
            ['-1'],
            ['abc'],
            ['1.5'],
            [' 1'],
            [''],
            ['1e3'],
        ];
    }

    public function testValidTagIsUppercasedAndPassedToLowLevelFrontend(): void
    {
        $commandTester = $this->getCommandTester([['A', 'B', '<info>C</info>']], ['CONFIG_SCOPES']);
        $commandTester->execute(['tag' => ' config_Scopes ', '--limit' => '3']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('A' . PHP_EOL . 'B' . PHP_EOL . '<info>C</info>' . PHP_EOL, $commandTester->getDisplay());
    }

    public function testEntriesOfAllCacheFrontendsAreListedOnce(): void
    {
        $commandTester = $this->getCommandTester([['A', 'B'], ['B', 'C']], ['FPC']);
        $commandTester->execute(['tag' => 'fpc']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(['A', 'B', 'C'], $this->getLines($commandTester));
    }

    /**
     * @dataProvider getLimits
     */
    #[DataProvider('getLimits')]
    public function testLimitIsAppliedToAllCacheFrontends(string $limit, array $expectedIds): void
    {
        $commandTester = $this->getCommandTester([['A'], ['B', 'C']]);
        $commandTester->execute(['tag' => 'foo', '--limit' => $limit]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame($expectedIds, $this->getLines($commandTester));
    }

    public static function getLimits(): array
    {
        return [
            ['0', ['A', 'B', 'C']],
            ['1', ['A']],
            ['2', ['A', 'B']],
            ['10', ['A', 'B', 'C']],
        ];
    }

    public function testStaleEntriesAreNotListed(): void
    {
        $commandTester = $this->getCommandTester([['A', 'B'], ['C']], null, ['B', 'C']);
        $commandTester->execute(['tag' => 'foo']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(['A'], $this->getLines($commandTester));
    }

    public function testLimitIsAppliedAfterRemovingStaleEntries(): void
    {
        $commandTester = $this->getCommandTester([['A', 'B', 'C']], null, ['A']);
        $commandTester->execute(['tag' => 'foo', '--limit' => '1']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(['B'], $this->getLines($commandTester));
    }

    public function testNoMatchingEntriesGivesEmptyOutput(): void
    {
        $commandTester = $this->getCommandTester([[], []]);
        $commandTester->execute(['tag' => 'foo']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testCacheBackendErrorIsReported(): void
    {
        $lowLevelFrontend = $this->createMock(Core::class);
        $lowLevelFrontend->method('getIdsMatchingTags')->willThrowException(new Exception('Backend down'));

        $commandTester = new CommandTester(new ListEntriesByTag($this->getCacheFrontendPool([$lowLevelFrontend])));
        $commandTester->execute(['tag' => 'foo']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Backend down', $commandTester->getDisplay());
    }

    private function getCommandTester(
        array $idsPerFrontend,
        ?array $expectedTags = null,
        array $staleIds = []
    ): CommandTester {
        $lowLevelFrontends = [];
        foreach ($idsPerFrontend as $ids) {
            $lowLevelFrontend = $this->createMock(Core::class);
            $invocation = $lowLevelFrontend->expects($this->once())->method('getIdsMatchingTags');
            if ($expectedTags !== null) {
                $invocation->with($expectedTags);
            }

            $invocation->willReturn($ids);
            $lowLevelFrontends[] = $lowLevelFrontend;
        }

        return new CommandTester(new ListEntriesByTag($this->getCacheFrontendPool($lowLevelFrontends, $staleIds)));
    }

    private function getCacheFrontendPool(array $lowLevelFrontends, array $staleIds = []): Pool
    {
        $frontends = [];
        $frontendSettings = [];
        foreach ($lowLevelFrontends as $index => $lowLevelFrontend) {
            $frontend = $this->createMock(FrontendInterface::class);
            $frontend->method('getLowLevelFrontend')->willReturn($lowLevelFrontend);
            $frontend->method('test')->willReturnCallback(
                fn (string $cacheId) => in_array($cacheId, $staleIds, true) ? false : 1
            );
            $frontends[] = $frontend;
            $frontendSettings[$index === 0 ? Pool::DEFAULT_FRONTEND_ID : 'frontend' . $index] = [];
        }

        $factory = $this->createMock(Factory::class);
        $factory->method('create')->willReturnOnConsecutiveCalls(...$frontends);

        return new Pool($this->createMock(DeploymentConfig::class), $factory, $frontendSettings);
    }

    private function getLines(CommandTester $commandTester): array
    {
        return array_values(array_filter(explode(PHP_EOL, $commandTester->getDisplay())));
    }
}
