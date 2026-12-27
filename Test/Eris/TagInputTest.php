<?php

declare(strict_types=1);

namespace Yireo\CacheDebugger\Test\Eris;

use Eris\Generator\ChooseGenerator;
use Eris\Generator\ElementsGenerator;
use Eris\TestTrait;
use Magento\Framework\App\Cache\Frontend\Pool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CacheDebugger\Console\Command\ListEntriesByTag;

class TagInputTest extends TestCase
{
    use TestTrait {
        getTestCaseAttributes as private readErisAttributes;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!method_exists(TestCase::class, 'name')) {
            self::erisSetupBeforeClass();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!method_exists(TestCase::class, 'name')) {
            $this->erisSetup();
        }
    }

    public function getTestCaseAttributes(): array
    {
        return method_exists(TestCase::class, 'name') ? $this->readErisAttributes() : ['method' => [], 'class' => []];
    }

    public function testMalformedTagNeverTouchesTheBackend(): void
    {
        $this->forAll(
            new ChooseGenerator(0, PHP_INT_MAX),
            ElementsGenerator::fromArray(['.', '/', '-', ' ', "\n", '<', "\x00", 'é']),
            new ChooseGenerator(0, PHP_INT_MAX)
        )->then(function (int $left, string $separator, int $right): void {
            $pool = $this->createMock(Pool::class);
            $pool->expects($this->never())->method('rewind');
            $tester = new CommandTester(new ListEntriesByTag($pool));

            $status = $tester->execute(
                ['tag' => 't' . $left . $separator . $right],
                ['capture_stderr_separately' => true]
            );
            $this->assertSame(Command::INVALID, $status);
            $this->assertSame('', $tester->getDisplay());
            $this->assertStringContainsString('Invalid cache tag', $tester->getErrorOutput());
        });
    }
}
