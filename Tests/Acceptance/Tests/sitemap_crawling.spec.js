import {test, expect} from '@playwright/test';
import * as helpers from './helpers';

// The sitemap configuration is stored on the root page "Welcome" (uid 1) of the devbox
const rootPageId = 1;
const configurationName = 'sitemap-acceptance';

/**
 * The edit form is either shown in the content frame of the backend or as the page itself
 */
async function editForm(page) {
    const contentFrame = page.locator('iframe[name="list_frame"]');
    return (await contentFrame.count()) > 0 ? contentFrame.contentFrame() : page;
}

function removeSitemapConfiguration() {
    helpers.query(`DELETE FROM tx_crawler_queue WHERE configuration = '${configurationName}' OR parameters LIKE '%SitemapCallback%';`);
    helpers.query(`DELETE FROM tx_crawler_configuration WHERE name = '${configurationName}';`);
}

/**
 * The devbox site has the base "/", so the host for crawling comes from the base URL of the configuration
 */
function addSitemapConfiguration(baseURL) {
    helpers.query(
        'INSERT INTO tx_crawler_configuration (pid, name, sitemap, sitemap_url, base_url, configuration, exclude) '
        + `VALUES (${rootPageId}, '${configurationName}', 1, '', '${baseURL}', '', '');`
    );
}

/**
 * The absolute URLs of the <loc> elements of an XML document
 */
function locations(xml, baseURL) {
    return [...xml.matchAll(/<loc>\s*([^<]+?)\s*<\/loc>/g)].map((match) =>
        new URL(match[1].replaceAll('&amp;', '&'), baseURL).href
    );
}

test.describe('Crawl sitemap.xml', () => {
    test.beforeEach(() => {
        removeSitemapConfiguration();
    });

    test.afterEach(() => {
        removeSitemapConfiguration();
    });

    test('Configuration record only shows the sitemap fields when crawling the sitemap', {tag: '@v14'}, async ({page}) => {
        await helpers.loginBackend(page);
        await page.goto(`/typo3/record/edit?edit[tx_crawler_configuration][${rootPageId}]=new`);
        const form = await editForm(page);

        await expect(form.getByLabel('Configuration', {exact: true})).toBeVisible();
        await expect(form.getByLabel('Sitemap URL', {exact: true})).toHaveCount(0);

        await form.getByLabel('Name', {exact: true}).fill(configurationName);
        await form.getByLabel('Crawl sitemap.xml', {exact: true}).check();

        // The form is saved and reloaded with the sitemap fields
        await page.getByRole('button', {name: 'Save and refresh'}).click();
        await expect(page.locator('#nprogress')).toHaveCount(0);
        await expect(form.getByLabel('Sitemap URL', {exact: true})).toBeVisible();
        await expect(form.getByLabel('Configuration', {exact: true})).toHaveCount(0);
        await expect(form.getByLabel('Pids only', {exact: true})).toHaveCount(0);
        await expect(form.getByLabel('Base URL', {exact: true})).toBeVisible();

        await form.getByLabel('Sitemap URL', {exact: true}).fill('/sitemap-type/pages/sitemap.xml');
        await form.getByRole('button', {name: 'Save'}).click();
        await expect(page.locator('#nprogress')).toHaveCount(0);

        await expect.poll(() => helpers.query(
            `SELECT CONCAT(sitemap, ' ', sitemap_url) FROM tx_crawler_configuration WHERE name = '${configurationName}';`
        )).toBe('1 /sitemap-type/pages/sitemap.xml');
    });

    test('Start crawling shows the sitemap of a sitemap configuration', {tag: '@v14'}, async ({page, baseURL}) => {
        addSitemapConfiguration(baseURL);

        await helpers.loginBackend(page);
        await helpers.openCrawlerModuleStartCrawling(page);
        const frame = page.locator('iframe[name="list_frame"]').contentFrame();
        await frame.locator('select[name="configurationSelection[]"]').selectOption(configurationName);
        await frame.getByRole('button', {name: 'Update'}).click();
        await expect(page.locator('#nprogress')).toHaveCount(0);

        await expect(frame.getByRole('document')).toContainText('Sitemap: ' + new URL('/sitemap.xml', baseURL).href);
    });

    test('URLs of the sitemap are added to the queue and crawled', {tag: '@v14'}, async ({request, baseURL}) => {
        addSitemapConfiguration(baseURL);
        const sitemapUrl = new URL('/sitemap.xml', baseURL).href;

        // Queueing the configuration adds one entry, which reads the sitemap
        const output = helpers.typo3(`crawler:buildQueue ${rootPageId} ${configurationName} --mode=queue`);
        expect(output).toContain('Sitemap: ' + sitemapUrl);
        expect(helpers.query(
            "SELECT COUNT(*) FROM tx_crawler_queue WHERE parameters LIKE '%SitemapCallback%' AND exec_time = 0;"
        )).toBe('1');

        helpers.processCrawlerQueue();

        // The sitemap entry reports the URLs it added to the queue
        const sitemapResult = helpers.query(
            "SELECT result_data FROM tx_crawler_queue WHERE parameters LIKE '%SitemapCallback%';"
        );
        expect(sitemapResult).toContain('queued');
        expect(sitemapResult).not.toContain('HTTP status');

        // Every URL of the pages sitemap of the devbox is queued and crawled
        const index = await (await request.get('/sitemap.xml')).text();
        const pagesSitemap = locations(index, baseURL).find((url) => url.includes('/sitemap-type/pages/'));
        const pageUrls = locations(await (await request.get(pagesSitemap)).text(), baseURL);
        expect(pageUrls.length).toBeGreaterThan(0);

        const queuedUrls = helpers.query(
            `SELECT parameters FROM tx_crawler_queue WHERE configuration = '${configurationName}' AND exec_time > 0;`
        ).split('\n').map((parameters) => JSON.parse(parameters).url);
        for (const url of pageUrls) {
            expect(queuedUrls, url).toContain(url);
        }
    });
});
