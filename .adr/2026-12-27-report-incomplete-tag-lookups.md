# Report incomplete cache tag lookups

- Date: 2026-12-27
- Status: Accepted

## Context

Magento cache frontends do not all support tag enumeration. The generic Symfony tag adapter exposes a lookup method but always returns an empty list. Treating that as a successful lookup made its result indistinguishable from a genuine zero-match result.

## Decision

`Yireo\CacheDebugger\Console\Command\ListEntriesByTag` verifies the active cache adapter before looking up IDs. On the legacy frontend it uses the tag capability advertised by the active backend. On Symfony it inspects the active tag adapter because Magento exposes no public capability check, and configuration alone cannot detect an adapter fallback. Accept Magento's filesystem and Redis-compatible Symfony tag indexes, including Valkey. Reject unknown or non-enumerating Symfony adapters instead of producing a potentially misleading result.

The command buffers results until all frontends have been checked and uses stderr for a diagnostic on failure. It does not expose backend exception messages, which can include connection details.

## Consequences

- Successful output is unchanged. An unsupported frontend now fails rather than looking like an empty successful result. Scripts should check the exit code before consuming stdout.
- The Symfony check relies on the structure of Magento's low-level cache frontend. If that changes, the command fails rather than assuming it can enumerate tags.
- External full-page caches and two-level caches are outside the verified scope. Storage failures that Magento itself reports as misses are not distinguishable from ordinary misses.
