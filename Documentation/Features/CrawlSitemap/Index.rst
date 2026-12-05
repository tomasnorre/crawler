..  include:: /Includes.rst.txt

..  _crawl-sitemap:

=================
Crawl sitemap.xml
=================

..  versionadded:: 14.0.0

Instead of walking the page tree, a crawler configuration can crawl the URLs
of the XML sitemap of a site. This is useful for records shown on a detail
page, like news, which have no page of their own: EXT:seo already lists them in
the sitemap, so no page TSconfig with parameter ranges is needed.

Create a :ref:`configuration record <backend-configuration-record>` on the
root page of the site and enable :guilabel:`Crawl sitemap.xml`. The form then
only shows the fields that apply to a sitemap:

:guilabel:`Sitemap URL`
    Leave empty to crawl `sitemap.xml` of the site, fx.
    `https://example.com/sitemap.xml`. A path, fx.
    `/sitemap-type/news/sitemap.xml`, is resolved against the URL of the root
    page of the site. An absolute URL is used as it is.

:guilabel:`Protocol for crawling` and :guilabel:`Base URL`
    Applied to the sitemap URL like to page URLs. A site with a base without
    host, like `/`, needs the :guilabel:`Base URL`, as the sitemap is fetched
    by HTTP.

The configuration only applies to the page it is stored on, so the sitemap is
read once, not for every page of the tree.

How it works
============

#.  Queueing the configuration, in the :guilabel:`Start Crawling` backend
    module or with `crawler:buildQueue`, adds a single queue entry for the
    sitemap. The backend module shows it as `Sitemap: <URL>`.
#.  When the queue worker processes this entry, the queue callback
    `AOE\Crawler\Sitemap\SitemapCallback` fetches the sitemap. Sitemaps of a
    sitemap index, like the one of EXT:seo, are read as well, up to three
    levels deep.
#.  Every URL of the sitemap is added to the queue with the name of the
    configuration and crawled like any other URL:

    *   Only URLs on the host of the sitemap are added, as the sitemap protocol
        demands. Other URLs are counted as skipped.
    *   The URL is matched against the routes of the site to find its page,
        fx. the detail page of a news record. The page is used for the
        :ref:`exclusion from crawling <exclude-from-crawling>` and is shown in
        the crawler log. A URL without page belongs to the page of the
        configuration.
    *   The `<priority>` of a URL decides its
        :ref:`priority <priority-crawling>`. Without `<priority>`, the
        `sitemap_priority` of its page is used.

The result of the sitemap entry in the crawler log lists how many URLs were
queued, how many were queued already and how many were skipped, as well as the
sitemaps that could not be read.

Compressed sitemaps (`sitemap.xml.gz`) are not supported.
