import {test, defineCacheDebuggerTests} from '@yireo-cachedebugger/cache-debugger';

/**
 * Renders pages in the Luma theme and checks that the resulting cache entries are listed by cache:debug:list-by-tag
 *
 * See cache-debugger-hyva-test.spec.ts for Hyva
 */
test.describe('Cache debugger (Luma)', function () {
    defineCacheDebuggerTests('luma');
});
