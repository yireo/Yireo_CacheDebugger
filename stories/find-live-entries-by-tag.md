%title: Find live cache entries by tag
%status: complete
---

**As a** Magento operator,
**I want to** list live cache IDs for a tag,
**So that** I can see what the tag currently covers without clearing the cache.

## Acceptance criteria

### when-the-tag-matches-entries-in-both-frontends

**Given** the default and built-in page caches contain live entries with the same tag
**When** I look up the tag in lowercase
**Then** I get the matching IDs from both frontends, one per line, without duplicate IDs.

Coverage: `BackendLookupTest::testFilesystem`, `testRedis` and `testValkey`; unit `ListEntriesByTagTest::testEntriesOfAllCacheFrontendsAreListedOnce`.

### when-matches-have-been-removed

**Given** an ID is still listed in a tag index but its entry no longer exists
**When** I look up the tag
**Then** the dead ID is not printed.

Coverage: unit `ListEntriesByTagTest::testStaleEntriesAreNotListed` and `testLimitIsAppliedAfterRemovingStaleEntries`; integration `ListEntriesByTagTest::testEntriesCleanedByTagAreNotListed`.

### when-a-limit-is-requested

**Given** several live IDs match the tag
**When** I request `--limit=1`
**Then** the command prints one matching ID.

Coverage: `BackendLookupTest` and unit `ListEntriesByTagTest::testLimitIsAppliedToAllCacheFrontends` (including `0` for unlimited output).
