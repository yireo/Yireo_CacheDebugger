%title: Distinguish an empty lookup from an incomplete lookup
%status: complete
---

**As a** Magento operator using the command in a shell or script,
**I want to** distinguish a tag with no matches from a lookup that did not finish,
**So that** I do not make decisions based on incomplete results.

## Acceptance criteria

### when-there-are-no-matches

**Given** the configured frontends can list entries by tag
**When** no live entry matches the requested tag
**Then** the command exits successfully with no output.

Coverage: `BackendLookupTest` and integration `ListEntriesByTagTest::testUnknownTagGivesEmptyOutput`.

### when-one-frontend-cannot-list-by-tag

**Given** one frontend yields an ID but another cannot enumerate tags
**When** I look up the tag, even with `--limit=1`
**Then** the command fails, prints a diagnostic on stderr and emits no partial IDs.

Coverage: unit `ListEntriesByTagTest::testUnsupportedFrontendDoesNotProducePartialResults` and integration `BackendLookupTest::testGenericSymfonyBackendDoesNotReportAnEmptySuccess`.

### when-a-backend-throws-an-error

**Given** a frontend fails during lookup
**When** I run the command
**Then** it fails without partial IDs and identifies the failing frontend on stderr without printing connection details.

Coverage: unit `ListEntriesByTagTest::testCacheBackendErrorIsReported`.

### when-input-is-invalid

**Given** a malformed tag or a negative or otherwise invalid limit
**When** I run the command
**Then** it rejects the input without accessing the cache and reports the error on stderr.

Coverage: unit `ListEntriesByTagTest::testInvalidTagIsRejected`, `testInvalidLimitIsRejected` and Eris `TagInputTest::testMalformedTagNeverTouchesTheBackend`.
