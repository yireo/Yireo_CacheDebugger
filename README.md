# Yireo Cache Debugger

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/yireo/module-cache-debugger)

</div>
<!-- badges.specs.end -->


Use this Magento 2 module to list live cache entry IDs associated with a tag. It searches Magento's configured cache frontends, including the default cache and the built-in full-page cache. It does not print cache values or flush the cache.

## Installation

```shell
composer require yireo/module-cache-debugger
bin/magento module:enable Yireo_CacheDebugger
bin/magento setup:upgrade
```

## Usage

```shell
bin/magento cache:debug:list-by-tag layout_general_cache_tag
bin/magento cache:debug:list-by-tag FPC --limit=10
```

Tags are case-insensitive and accept letters, digits and underscores. Successful output is one ID per line, without duplicates; order is not guaranteed. `--limit` (or `-l`) caps output after all frontends have been checked. The default, `0`, is unlimited. A limit does not reduce the backend work, so use care with tags matching many entries.

| Exit code | Meaning |
|---|---|
| `0` | Lookup completed. Empty output means Magento's tag indexes yielded no live matches. |
| `1` | A frontend does not support lookup or the lookup failed. Check stderr; no partial IDs are printed. |
| `2` | The tag or limit is invalid. Check stderr. |

The verified backends are Magento's filesystem, Redis and Valkey tag indexes. On legacy Magento versions without a dedicated Valkey backend, use Magento's Redis backend for a Valkey server. Other legacy backends that advertise tag lookup are still queried, but are outside the verified scope, as are two-level caches and arbitrary third-party adapters. External caches such as Varnish are not inspected. Results rely on Magento's tag indexes and are not an atomic snapshot of a changing cache. The command cannot detect storage failures that Magento itself reports as misses.

See the [operator story](stories/find-live-entries-by-tag.md) and [failure-handling story](stories/distinguish-empty-from-incomplete.md) for acceptance criteria and test references.

## Backend verification

`BackendLookupTest` exercises Magento's actual frontend factory for both the default and built-in full-page cache. Filesystem runs without extra services. To also run the Redis and Valkey cases, give the Magento PHPUnit integration test process `CACHE_DEBUGGER_REDIS_HOST` and `CACHE_DEBUGGER_VALKEY_HOST` pointing to **disposable test servers** on port 6379. Unconfigured network cases are reported as skipped, not passed.

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CacheDebugger/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CacheDebugger/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CacheDebugger/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CacheDebugger/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CacheDebugger/compile.yml?label=compile)

</div>
<!-- badges.test.end -->
