<?php

declare(strict_types=1);

namespace AOE\Crawler\Sitemap;

/*
 * (c) 2026 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
 *
 * This file is part of the TYPO3 Crawler Extension.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use AOE\Crawler\Queue\CrawlRun;
use AOE\Crawler\Queue\CrawlRunMode;
use AOE\Crawler\Queue\Interface\QueueCallbackInterface;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\TypedArray;
use Psr\Clock\ClockInterface;

/**
 * Reads the XML sitemap of a sitemap crawler configuration and adds its URLs to the queue.
 * Added to the queue by QueueEntryWriter->addUrlsOfConfiguration().
 *
 * Only URLs on the host of the sitemap are added, like the sitemap protocol demands.
 *
 * @internal
 */
final readonly class SitemapCallback implements QueueCallbackInterface
{
    public const PARAMETER_SITEMAP_URL = 'sitemapUrl';
    public const PARAMETER_CONFIGURATION = 'configuration';
    public const PARAMETER_PAGE_ID = 'pageId';
    public const PARAMETER_SET_ID = 'setId';

    /**
     * Only needed for the run, the URLs of the sitemap are scheduled to the time the sitemap is read
     */
    private const REQUESTS_PER_MINUTE = 60;

    private const RESULT_QUEUED = 'queued';
    private const RESULT_DUPLICATES = 'duplicates';
    private const RESULT_SKIPPED = 'skipped';

    public function __construct(
        private SitemapReader $sitemapReader,
        private SitemapPageResolver $sitemapPageResolver,
        private QueueEntryWriter $queueEntryWriter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<array-key, mixed> $parameters
     * @return array{sitemap: string, queued: int, duplicates: int, skipped: int, errors: list<string>}
     */
    #[\Override]
    public function execute(array $parameters): array
    {
        $values = new TypedArray($parameters);
        $sitemapUrl = $values->getString(self::PARAMETER_SITEMAP_URL);
        $sitemap = $this->sitemapReader->read($sitemapUrl);
        $now = $this->clock->now()->getTimestamp();
        $run = new CrawlRun(
            $now,
            self::REQUESTS_PER_MINUTE,
            CrawlRunMode::AddToQueue,
            setId: $values->getInt(self::PARAMETER_SET_ID)
        );
        $configuration = new CrawlerConfiguration([
            'key' => $values->getString(self::PARAMETER_CONFIGURATION),
        ]);
        $fallbackPageId = $values->getInt(self::PARAMETER_PAGE_ID);
        $sitemapHost = parse_url($sitemapUrl, PHP_URL_HOST);

        $counts = [
            self::RESULT_QUEUED => 0,
            self::RESULT_DUPLICATES => 0,
            self::RESULT_SKIPPED => 0,
        ];
        foreach ($sitemap->getEntries() as $entry) {
            if (parse_url($entry->url, PHP_URL_HOST) !== $sitemapHost) {
                $counts[self::RESULT_SKIPPED]++;
                continue;
            }
            $added = $this->queueEntryWriter->addUrl(
                $run,
                $this->sitemapPageResolver->resolvePageId($entry->url) ?? $fallbackPageId,
                $entry->url,
                $configuration,
                $now,
                priority: $entry->getCrawlPriority()
            );
            $counts[$added ? self::RESULT_QUEUED : self::RESULT_DUPLICATES]++;
        }

        return [
            'sitemap' => $sitemapUrl,
        ] + $counts + [
            'errors' => $sitemap->getErrors(),
        ];
    }
}
