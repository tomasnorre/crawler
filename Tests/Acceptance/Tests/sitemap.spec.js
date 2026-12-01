const { test, expect } = require('@playwright/test');

const locs = (xml) =>
    [...xml.matchAll(/<loc>\s*([^<]+?)\s*<\/loc>/g)].map((m) => m[1]);

test.describe('XML sitemap', () => {
    test('/sitemap.xml is a sitemap index', async ({ request }) => {
        const response = await request.get('/sitemap.xml');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('xml');

        const body = await response.text();
        expect(body).toContain('<sitemapindex');
        expect(body).not.toContain('<urlset');
        expect(locs(body).length).toBeGreaterThan(0);
    });

    test('every sitemap in the index is valid and has URLs', async ({ request, baseURL }) => {
        const index = await (await request.get('/sitemap.xml')).text();
        const sitemapUrls = locs(index);
        expect(sitemapUrls.length).toBeGreaterThan(0);

        for (const url of sitemapUrls) {
            // Links must be absolute and on the same host as the site under test
            expect(url, `index link ${url}`).toMatch(/^https:\/\//);
            expect(new URL(url).host).toBe(new URL(baseURL).host);
            // Matches the routeEnhancer: /sitemap-type/<name>/sitemap.xml
            expect(url).toMatch(/\/sitemap-type\/[a-z0-9_]+\/sitemap\.xml$/);

            const response = await request.get(url);
            expect(response.status(), url).toBe(200);
            expect(response.headers()['content-type'], url).toContain('xml');

            const xml = await response.text();
            expect(xml, url).toContain('<urlset');
            expect(locs(xml).length, `${url} has no <loc> entries`).toBeGreaterThan(0);
        }
    });

    test('page URLs from the pages sitemap respond with 200', async ({ request }) => {
        const index = await (await request.get('/sitemap.xml')).text();
        const pagesSitemap = locs(index).find((u) => u.includes('/sitemap-type/pages/'));
        expect(pagesSitemap, 'pages sitemap missing from index').toBeDefined();

        const urls = locs(await (await request.get(pagesSitemap)).text()).slice(0, 10);
        for (const url of urls) {
            expect((await request.get(url)).status(), url).toBe(200);
        }
    });
});
