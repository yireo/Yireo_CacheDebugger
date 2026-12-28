import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export const LUMA_THEME = 'Magento/luma';

export const LAYOUT_TAG = 'layout_general_cache_tag';

export const FPC_TAG = 'fpc';

export type Theme = 'luma' | 'hyva';

const token = () => process.env.TEST_TOKEN;

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

export function runMagentoSuccessfully(args: string[]): string {
    const result = runMagento(args);
    expect(result.status, result.output).toBe(0);

    return result.output;
}

export function listByTag(tag: string, limit?: number): string[] {
    const args = ['cache:debug:list-by-tag', tag];
    if (limit !== undefined) {
        args.push('--limit=' + limit);
    }

    return runMagentoSuccessfully(args)
        .split('\n')
        .map(line => line.trim())
        .filter(line => line !== '');
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time
 */
export async function configureStore(page: Page, theme: Theme) {
    const requestData = theme === 'hyva' ? {theme: HYVA_THEME} : {};
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify(requestData)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [...(data.error ? [String(data.error)] : []), ...(data.result?.theme?.errors ?? [])];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

/**
 * Open the homepage with a unique query string and check that it is rendered by the expected theme
 */
export async function openHomepage(page: Page, theme: Theme) {
    const response = await page.goto('/?cache_debugger=' + Date.now());
    expect(response, 'Response of homepage').not.toBeNull();
    expect(response!.status()).toBe(200);

    const themePath = '/frontend/' + (theme === 'hyva' ? HYVA_THEME : LUMA_THEME) + '/';
    expect(await page.content(), `Homepage is rendered with theme ${themePath}`).toContain(themePath);

    return response!;
}

/**
 * Scenarios shared by the Luma and Hyva spec files
 *
 * The tests clean and toggle global caches, so they run serially
 */
export function defineCacheDebuggerTests(theme: Theme) {
    test.describe.configure({mode: 'serial'});

    test('lists the layout cache entries of a rendered page', async function ({page}) {
        await configureStore(page, theme);
        runMagentoSuccessfully(['cache:clean', 'layout']);
        expect(listByTag(LAYOUT_TAG)).toEqual([]);

        await openHomepage(page, theme);

        const cacheIds = listByTag(LAYOUT_TAG);
        expect(cacheIds.length).toBeGreaterThan(0);
        expect(cacheIds.some(cacheId => cacheId.includes('LAYOUT_FRONTEND_STORE')), cacheIds.join('\n')).toBe(true);
    });

    test('limits the number of listed entries', async function ({page}) {
        await configureStore(page, theme);
        await openHomepage(page, theme);

        expect(listByTag(LAYOUT_TAG).length).toBeGreaterThan(1);
        expect(listByTag(LAYOUT_TAG, 1)).toHaveLength(1);
    });

    test('lists the full page cache entries of a rendered page', async function ({page}) {
        await configureStore(page, theme);
        const fullPageCacheEnabled = /full_page:\s*1/.test(runMagentoSuccessfully(['cache:status']));
        runMagentoSuccessfully(['cache:enable', 'full_page']);

        try {
            runMagentoSuccessfully(['cache:clean', 'full_page']);
            expect(listByTag(FPC_TAG)).toEqual([]);

            const response = await openHomepage(page, theme);
            const tags = response.headers()['x-magento-tags'] ?? '';
            test.skip(tags.trim().toUpperCase() === FPC_TAG.toUpperCase(), `Homepage is not stored by the full page cache (X-Magento-Tags: ${tags})`);

            expect(listByTag(FPC_TAG).length).toBeGreaterThan(0);
        } finally {
            if (!fullPageCacheEnabled) {
                runMagentoSuccessfully(['cache:disable', 'full_page']);
            }
        }
    });
}
