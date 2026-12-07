import {test, expect} from '@playwright/test';
import * as helpers from './helpers';

// "Subpage Three" of the devbox. The extension crawler_acceptance (Tests/Acceptance/Fixtures/crawler_acceptance)
// adds the configuration "acceptanceEvents" to it with the ModifyPageTSconfigEvent, and expands its placeholder
// "_ACCEPTANCE_VALUES" to "first" and "second" with the ModifyParameterValuesEvent.
const pageId = 10;

test.describe('PSR-14 events', () => {
    test('ModifyPageTSconfigEvent adds a crawler configuration', {tag: '@v14'}, async ({page}) => {
        await helpers.loginBackend(page);
        await page.goto(`/typo3/module/page/crawler/start?id=${pageId}`);
        await expect(page.locator('#nprogress')).toHaveCount(0);
        const module = page.locator('iframe[name="list_frame"]').contentFrame();

        await expect(
            module.locator('select[name="configurationSelection[]"] option[value="acceptanceEvents"]')
        ).toHaveCount(1);
    });

    test('ModifyParameterValuesEvent expands an own placeholder', {tag: '@v14'}, async () => {
        const urls = helpers.typo3(`crawler:buildQueue ${pageId} acceptanceEvents --mode=url --no-ansi`);

        expect(urls).toContain('tx_acceptance=first');
        expect(urls).toContain('tx_acceptance=second');
        expect(urls).not.toContain('_ACCEPTANCE_VALUES');
    });
});
