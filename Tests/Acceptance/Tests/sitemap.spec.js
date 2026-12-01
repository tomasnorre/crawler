const { test, expect } = require('@playwright/test');

// The site base is host-less ("/"), so TYPO3 renders the <loc> entries as paths.
// Resolve them against the URL under test (devbox or classic mode).
const locs = (xml, baseURL) =>
    [...xml.matchAll(/<loc>\s*([^<]+?)\s*<\/loc>/g)].map((m) =>
        new URL(m[1].replaceAll('&amp;', '&'), baseURL).href
    );

test.describe('XML sitemap', () => {
    test('/sitemap.xml is a sitemap index', async ({ request, baseURL }) => {
        const response = await request.get('/sitemap.xml');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('xml');

        const body = await response.text();
        expect(body).toContain('<sitemapindex');
        expect(body).not.toContain('<urlset');
        expect(locs(body, baseURL).length).toBeGreaterThan(0);
    });

    test('every sitemap in the index is valid and has URLs', async ({ request, baseURL }) => {
        const index = await (await request.get('/sitemap.xml')).text();
        const sitemapUrls = locs(index, baseURL);
        expect(sitemapUrls.length).toBeGreaterThan(0);

        for (const url of sitemapUrls) {
            // Links must point to the site under test
            expect(new URL(url).host, `index link ${url}`).toBe(new URL(baseURL).host);
            // Matches the routeEnhancer: /sitemap-type/<name>/sitemap.xml
            expect(url).toMatch(/\/sitemap-type\/[a-z0-9_]+\/sitemap\.xml$/);

            const response = await request.get(url);
            expect(response.status(), url).toBe(200);
            expect(response.headers()['content-type'], url).toContain('xml');

            const xml = await response.text();
            expect(xml, url).toContain('<urlset');
            expect(locs(xml, baseURL).length, `${url} has no <loc> entries`).toBeGreaterThan(0);
        }
    });

    test('page URLs from the pages sitemap respond with 200', async ({ request, baseURL }) => {
        const index = await (await request.get('/sitemap.xml')).text();
        const pagesSitemap = locs(index, baseURL).find((u) => u.includes('/sitemap-type/pages/'));
        expect(pagesSitemap, 'pages sitemap missing from index').toBeDefined();

        const urls = locs(await (await request.get(pagesSitemap)).text(), baseURL).slice(0, 10);
        for (const url of urls) {
            expect((await request.get(url)).status(), url).toBe(200);
        }
    });
});
