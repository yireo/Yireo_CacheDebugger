<?php

declare(strict_types=1);

namespace Yireo\CacheDebugger\Console\Command;

use Magento\Framework\App\Cache\Frontend\Pool;
use Magento\Framework\Cache\Frontend\Adapter\Symfony\LowLevelFrontend;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\FilesystemTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\RedisTagAdapter;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class ListEntriesByTag extends Command
{
    public function __construct(
        private readonly Pool $cacheFrontendPool,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Initialization of the command.
     */
    protected function configure()
    {
        $this->setName('cache:debug:list-by-tag');
        $this->setDescription('List caching entries by tag');
        $this->addArgument('tag', InputArgument::REQUIRED, 'Cache tag');
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Maximum number of entries (0 for no limit)', '0');
        parent::configure();
    }

    /**
     * CLI command description.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $cacheTag = trim((string)$input->getArgument('tag'), " \f\n\r\t\v\x00");
        if (!preg_match('/^[A-Za-z0-9_]+\z/', $cacheTag)) {
            $errors->writeln('Invalid cache tag: only use characters A-Z, a-z, 0-9 and _');
            return Command::INVALID;
        }

        $limit = (string)$input->getOption('limit');
        if (!ctype_digit($limit)) {
            $errors->writeln('Invalid limit: use a positive number or 0');
            return Command::INVALID;
        }

        $limit = (int)$limit;
        $frontendLabel = null;
        try {
            $cacheIds = [];
            foreach ($this->cacheFrontendPool as $frontendId => $cacheFrontend) {
                $frontendLabel = preg_replace('/[^A-Za-z0-9_.-]/', '?', (string)$frontendId);
                $lowLevel = $cacheFrontend->getLowLevelFrontend();
                $getIdsMatchingTags = [$lowLevel, 'getIdsMatchingTags'];
                if (!is_callable($getIdsMatchingTags) || !$this->supportsTagLookup($lowLevel)) {
                    $errors->writeln(sprintf('Cache frontend "%s" does not support tag lookup.', $frontendLabel));
                    return Command::FAILURE;
                }

                $cacheIds[] = array_filter(
                    $getIdsMatchingTags([strtoupper($cacheTag)]),
                    fn ($cacheId) => $cacheFrontend->test((string)$cacheId)
                );
            }
        } catch (Throwable) {
            $errors->writeln($frontendLabel === null ? 'Could not open Magento cache frontends.' :
                sprintf('Cache lookup failed for frontend "%s".', $frontendLabel));
            return Command::FAILURE;
        }

        $cacheIds = array_unique(array_merge(...$cacheIds));
        if ($limit > 0) {
            $cacheIds = array_slice($cacheIds, 0, $limit);
        }

        foreach ($cacheIds as $cacheId) {
            $output->writeln((string)$cacheId, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    private function supportsTagLookup(object $frontend): bool
    {
        if (class_exists(LowLevelFrontend::class) && $frontend instanceof LowLevelFrontend) {
            // Magento exposes no capability API; even its generic adapter implements the lookup method.
            $adapter = (new ReflectionProperty(LowLevelFrontend::class, 'adapter'))->getValue($frontend);
            return (class_exists(FilesystemTagAdapter::class) && $adapter instanceof FilesystemTagAdapter)
                || (class_exists(RedisTagAdapter::class) && $adapter instanceof RedisTagAdapter);
        }

        if (!is_callable([$frontend, 'getBackend'])) {
            return false;
        }

        $backend = $frontend->getBackend();
        return is_callable([$backend, 'getCapabilities'])
            && ($backend->getCapabilities()['tags'] ?? false);
    }
}
