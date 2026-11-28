import {test, defineCacheDebuggerTests} from '@yireo-cachedebugger/cache-debugger';

/**
 * Renders pages in the Hyva theme and checks that the resulting cache entries are listed by cache:debug:list-by-tag
 *
 * See cache-debugger-test.spec.ts for Luma
 */
test.describe('Cache debugger (Hyva)', function () {
    defineCacheDebuggerTests('hyva');
});
