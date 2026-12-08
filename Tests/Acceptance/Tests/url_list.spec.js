import { test, expect } from '@playwright/test';
import * as helpers from './helpers';

/*
 * A crawler configuration with two URLs per page, both with a "&" in the query string
 */
const configurationName = 'acceptance-two-urls';

test.describe('URL list of a configuration with two URLs', () => {
    test.beforeAll(() => {
        helpers.query(
            "INSERT INTO tx_crawler_configuration (pid, tstamp, crdate, name, configuration, base_url, exclude)"
            + ` VALUES (1, 0, 0, '${configurationName}', '&tx_acceptance=[1|2]', '', '');`
        );
    });

    test.afterAll(() => {
        helpers.query(`DELETE FROM tx_crawler_configuration WHERE name = '${configurationName}';`);
    });

    test('Start Crawling shows each URL without HTML tags', { tag: ['@v14'] }, async ({ page }) => {
        await helpers.loginBackend(page)
        await helpers.openCrawlerModuleStartCrawling(page)
        await page.locator('div.node:nth-child(2)').click();
        await expect(page.locator('#nprogress')).toHaveCount(0);
        const listFrame = page.locator('iframe[name="list_frame"]').contentFrame();
        await listFrame.locator('select[name="configurationSelection[]"]').selectOption(configurationName);
        await listFrame.getByRole('button', { name: 'Update' }).click();
        await expect(page.locator('#nprogress')).toHaveCount(0);

        const table = listFrame.locator('table.table-striped');
        await expect(table).toContainText('tx_acceptance=1&');
        await expect(table).toContainText('tx_acceptance=2&');
        await expect(table).not.toContainText('<br>');
        await expect(table).not.toContainText('&amp;');
    });

    test('Start Crawling shows the parameters and their values', { tag: ['@v14'] }, async ({ page }) => {
        await helpers.loginBackend(page)
        await helpers.openCrawlerModuleStartCrawling(page)
        await page.locator('div.node:nth-child(2)').click();
        await expect(page.locator('#nprogress')).toHaveCount(0);
        const listFrame = page.locator('iframe[name="list_frame"]').contentFrame();
        await listFrame.locator('select[name="configurationSelection[]"]').selectOption(configurationName);
        await listFrame.getByRole('button', { name: 'Update' }).click();
        await expect(page.locator('#nprogress')).toHaveCount(0);

        const cells = listFrame.locator('table.table-striped > tbody > tr').first().locator('> td');
        // Parameter configuration
        await expect(cells.nth(2)).toHaveText('&tx_acceptance=[1|2]');
        // Values: the values of each parameter, and the number of combinations
        const values = cells.nth(3);
        await expect(values.locator('td').first()).toHaveText(/&tx_acceptance=\s*\(2\)/);
        // innerText collapses the whitespace of the template, so the line break can only come from the <br/>
        await expect.poll(() => values.locator('td').nth(1).innerText()).toMatch(/^\s*1\s*\n\s*2\s*$/);
        await expect(values).toContainText('Comb: 2=2');
        await expect(values).not.toContainText('&amp;');
    });

    test('crawler:buildQueue lists each URL on its own line', { tag: ['@v14'] }, () => {
        // Playwright sets FORCE_COLOR, so without --no-ansi each line would start with a color code
        const output = helpers.typo3(`crawler:buildQueue 1 ${configurationName} --mode list --no-ansi`);

        expect(output).toMatch(/^\[[^\]]+\] \S+tx_acceptance=1&\S+$/m);
        expect(output).toMatch(/^\[[^\]]+\] \S+tx_acceptance=2&\S+$/m);
        expect(output).not.toContain('<br>');
        expect(output).not.toContain('&amp;');
    });
});
