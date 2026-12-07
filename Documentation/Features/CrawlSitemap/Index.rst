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
    page of the site. An absolute URL is used as it is. Only `http` and
    `https` URLs on a host of this TYPO3 instance are read. The sitemap URL
    decides which URLs are allowed, see :ref:`crawl-sitemap-allowed-urls`.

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

    *   Only allowed URLs are added, see :ref:`crawl-sitemap-allowed-urls`.
        Other URLs are counted as skipped.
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

..  _crawl-sitemap-allowed-urls:

Allowed URLs and requests
=========================

The sitemap must be on a host of this TYPO3 instance, see
:ref:`crawl-sitemap-instance-hosts`.

The sitemap URL of the configuration sets the *origin*: its scheme, host and
port, fx. `https://example.com`. As the
`sitemap protocol <https://www.sitemaps.org/protocol.html#location>`__
demands, every location must be on this origin:

*   the sitemaps of a sitemap index,
*   the URLs of a sitemap,
*   the target of a redirect.

The crawler never requests a location that is not allowed. So the content of a
sitemap can not make the crawler request other hosts.

Relative locations, fx. `/sitemap-type/pages/sitemap.xml` or `news.xml`, are
resolved against the URL of the sitemap they are found in. Host names are
compared without case, and a default port is the same as no port:
`https://EXAMPLE.com:443/` is on the origin `https://example.com`.

These locations are not allowed:

*   other schemes than `http` and `https`, fx. `javascript:`, `file:`,
    `ftp:` or `mailto:`,
*   other hosts, also subdomains like `www.example.com` for `example.com`, and
    protocol relative URLs like `//other.example.org/` to other hosts,
*   another scheme or port than the one of the sitemap URL, fx. `http://` URLs
    in a sitemap read by `https://`,
*   user credentials, like `https://user:secret@example.com/`, unless they are
    the ones of the sitemap URL,
*   malformed URLs, fx. with an invalid port or without host,
*   whitespace or control characters inside of the location. Whitespace around
    it is ignored.

A fragment, like `#section`, is removed from a URL before it is queued.

A sitemap that is not allowed is not read and listed with the errors of the
sitemap entry in the crawler log. A URL that is not allowed is counted as
skipped.

Redirects
---------

Redirects (HTTP status 301, 302, 303, 307 and 308) of a sitemap are followed
up to five times, if their target is allowed. A redirect to another origin,
like from `http://` to `https://`, is not followed and reported as error. Set
:guilabel:`Protocol for crawling` or :guilabel:`Base URL` to the URL the site
really uses instead.

..  _crawl-sitemap-instance-hosts:

Hosts of the instance
---------------------

The sitemap is generated by TYPO3 for its own sites, so it never needs another
host. The hosts of the TYPO3 instance are the hosts of

*   the base of a site, of its languages and of all their base variants,
*   the :guilabel:`Base URL` of a crawler configuration, as a site with a base
    without host, like `/`, is crawled with a base URL.

IP addresses, like `127.0.0.1` or `[::1]`, and `localhost` are never allowed,
not even if a site or a base URL uses them. Use a host name instead, fx.
`https://example.ddev.site`. Only the host name is checked, not the IP address
it resolves to, so a local development host that resolves to `127.0.0.1` can
be crawled.

A sitemap on another host is not read and listed with the errors of the
sitemap entry in the crawler log. As every location must be on the origin of
the sitemap, the URLs of the sitemap and the redirects are on a host of the
instance as well.
