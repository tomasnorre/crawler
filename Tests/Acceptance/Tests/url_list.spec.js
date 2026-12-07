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

    test('crawler:buildQueue lists each URL on its own line', { tag: ['@v14'] }, () => {
        // Playwright sets FORCE_COLOR, so without --no-ansi each line would start with a color code
        const output = helpers.typo3(`crawler:buildQueue 1 ${configurationName} --mode list --no-ansi`);

        expect(output).toMatch(/^\[[^\]]+\] \S+tx_acceptance=1&\S+$/m);
        expect(output).toMatch(/^\[[^\]]+\] \S+tx_acceptance=2&\S+$/m);
        expect(output).not.toContain('<br>');
        expect(output).not.toContain('&amp;');
    });
});
