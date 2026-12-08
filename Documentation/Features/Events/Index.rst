..  include:: /Includes.rst.txt
..  _psr14-events:

=============
PSR-14 Events
=============

..  versionadded:: 11.0.0

You can register your own PSR-14 Event Listener and extend the functionality of the
TYPO3 Crawler. In this section you will see which events that you can listen too.

..  contents::
    :caption: Events within the Crawler
    :depth: 1
    :local:

..  _psr14-modify-skip-page-event:

ModifySkipPageEvent
===================

With this event, you can implement your own logic whether a page should be skipped
or not, this can be basically a skip by uid, like in the example below. It can
also be a more complex logic that determines if it should be skipped or not.

Let's say you don't want to crawl pages with SEO priority 0.2 or lower.
This would then be the place to add your own listener to Modify the Skip Page logic
already implemented.

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _ModifySkipPageEventListener.php
        :caption: packages/my_extension/Classes/EventListener/ModifySkipPageEventListener.php

#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _ModifySkipPageEventListener_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml


..  _psr14-after-url-crawled-event:

AfterUrlCrawledEvent
====================

This event enables you to trigger, e.g a Vanish Ban for a specific URL after it's freshly
crawled. This ensures that your varnish cache will be up to date as well.

:php:`getResult()` returns the crawl result as :php:`AOE\Crawler\Value\CrawlResult`. It gives
the errors (:php:`getErrorLog()`), the log (:php:`getLog()`) and the frontend variables
(:php:`getVars()`) the crawled page reported, and its status (:php:`getStatus()`, "OK" or the errors).

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _AfterUrlCrawledEventListener.php
        :caption: packages/my_extension/Classes/EventListener/AfterUrlCrawledEventListener.php

#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _AfterUrlCrawledEventListener_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml

..  _psr14-invoke-queue-change-event:

InvokeQueueChangeEvent
======================

The InvokeQueueChangeEvent enables you to act on queue changes, fx. to start
processing the queue. It is dispatched when the backend module "Start Crawling"
or the command `crawler:buildQueue` adds URLs to the queue.

`getReason()` returns a `QueueChangeReason` enum: `QueueChangeReason::BackendModule`
or `QueueChangeReason::Command`. `getReasonDetailedText()` tells more about what
happened, for the backend module also by whom.

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _InvokeQueueChangeEventListener.php
        :caption: packages/my_extension/Classes/EventListener/AfterUrlCrawledEventListener.php

#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _InvokeQueueChangeEvent_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml

..  _psr14-after-url-added-to-queue-event:

AfterUrlAddedToQueueEvent
=========================

AfterUrlAddedToQueueEvent gives you the opportunity to trigger desired actions based on
e.g. which fields are changed. You have `uid` and `fieldArray` present for evaluation.

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _AfterUrlAddedToQueueEventListener.php
        :caption: packages/my_extension/Classes/EventListener/AfterUrlAddedToQueueEventListener.php


#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _AfterUrlAddedToQueueEventListener_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml

..  _psr14-before-queue-items-added-event:

BeforeQueueItemAddedEvent
=========================

This event can be used to check or modify a queue record before adding it to
the queue. This can be useful if you want certain actions in place based on, let's
say `Doktype` or SEO Priority.

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _BeforeQueueItemAddedEventListener.php
        :caption: packages/my_extension/Classes/EventListener/BeforeQueueItemAddedEventListener.php


#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _BeforeQueueItemAddedEventListener_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml

..  _psr14-after-queue-items-added-event:

AfterQueueItemAddedEvent
========================

The AfterQueueItemAddedEvent is dispatched after a queue entry is crawled,
before its result is saved. `getQueueId()` returns the uid of the queue entry
and `getCrawlResult()` the result as `AOE\Crawler\Value\CrawlResult`. With
`setCrawlResult()` you can replace the result that is saved.

..  versionchanged:: 14.0.0
    The event carries a `CrawlResult` instead of a field array.
    `getFieldArray()` and `setFieldArray()` are replaced by `getCrawlResult()`
    and `setCrawlResult()`.

..  rst-class:: bignums-xxl

#.  Create the event listener

    ..  literalinclude:: _AfterQueueItemAddedEventListener.php
        :caption: packages/my_extension/Classes/EventListener/AfterQueueItemAddedEventListener.php

#.  Register your event listener in :file:`Configuration/Services.yaml`

    ..  literalinclude:: _AfterQueueItemAddedEventListener_services.yaml
        :caption: packages/my_extension/Configuration/services.yaml

..  _psr14-modify-page-tsconfig-event:

ModifyPageTSconfigEvent
=======================

..  versionadded:: 14.0.0
    Replaces the deprecated hook :ref:`hooks-getPageTSconfigForId`.

With this event you can change the page TSconfig that the crawler reads its
configurations from, fx. to add a configuration to
`tx_crawler.crawlerCfg.paramSets` from your own code.

`getPageUid()` returns the page the configurations are read for. For a mounted
page, the page TSconfig is the one of the mount point page.
`getPageTSconfig()` and `setPageTSconfig()` read and change the page TSconfig as
an array.

The listener below adds the configuration `languages` to the page with uid 42.
It is registered by the :php:`#[AsEventListener]` attribute.

..  literalinclude:: _ModifyPageTSconfigEventListener.php
    :caption: packages/my_extension/Classes/EventListener/AddCrawlerConfigurationListener.php

..  _psr14-modify-parameter-values-event:

ModifyParameterValuesEvent
==========================

..  versionadded:: 14.0.0
    Replaces the deprecated hook :ref:`hooks-expandParameters`.

With this event you can expand your own placeholders in the parameters of a
crawler configuration, or change the values the crawler found.

A parameter value in square brackets is split by `|` into parts. Fx.
`&tx_shop[product]=[1-3|_PRODUCTS]` has the parts `1-3` and `_PRODUCTS`. The
event is dispatched once for each part:

*   `getParameterName()` returns the name of the parameter, fx. `tx_shop[product]`
*   `getPart()` returns the part, without spaces around it, fx. `_PRODUCTS`
*   `getPageUid()` returns the page the URLs are built for
*   `getValues()` returns what the crawler made of the part: the numbers of a
    range, the uids of a `_TABLE:` part, or else the part itself
*   `setValues()` replaces the values of the part

The crawler builds one URL for each value.

The listener below replaces the placeholder `_PRODUCTS` with the ids of the
products. It is registered by the :php:`#[AsEventListener]` attribute.

..  literalinclude:: _ModifyParameterValuesEventListener.php
    :caption: packages/my_extension/Classes/EventListener/ExpandProductPlaceholderListener.php

..  _psr14-modify-crawler-configurations-event:

ModifyCrawlerConfigurationsEvent
================================

..  versionadded:: 14.0.0
    Replaces the deprecated hook :ref:`hooks-processUrls`.

With this event you can change the crawler configurations of a page after the
crawler found them in the page TSconfig and in the crawler configuration
records. You can add, remove or replace configurations, or change the URLs of a
configuration.

*   `getPageUid()` returns the page the configurations are found for
*   `getConfigurations()` returns the configurations as
    :php:`AOE\Crawler\Value\CrawlerConfiguration` objects, keyed by their name
*   `setConfigurations()` replaces the configurations

..  note::
    The configuration selector of the backend module "Start Crawling" does not
    list the configurations a listener adds. Without a selection, they are
    crawled with the other configurations. With a selection, they are only
    crawled if their name is selected, fx. with
    `crawler:buildQueue <startPageUid> <name>`. To add a configuration that editors can
    select, use the :ref:`psr14-modify-page-tsconfig-event` instead.
    "Start Crawling" only lists the configurations in the page TSconfig of the
    page you start crawling from, so add the configuration for this page and
    the pages below it, or use a crawler configuration record.

A :php:`CrawlerConfiguration` can not be changed. To change one, create a new
one with the changed values. Its properties are:

*   `settings`: the settings of the configuration, fx. `key`,
    `procInstrFilter` and `baseUrl`
*   `parameters`: the parameters as written in the configuration, fx.
    `['L' => '[0|1]']`
*   `expandedParameters`: the values of each parameter, fx. `['L' => [0, 1]]`
*   `queryStrings`: the query strings of the URLs the crawler adds to the queue,
    fx. `['?id=5&L=0', '?id=5&L=1']`
*   `origin`: where the configuration comes from, `pagets` or
    `tx_crawler_configuration_<uid>`

Two methods help to create configurations:

*   `withUrls($expandedParameters, $queryStrings)` returns a copy of the
    configuration with other expanded parameters and query strings. The
    settings, parameters and origin stay the same, so the copy has the same
    hash in the queue as the original configuration.
*   `CrawlerConfiguration::fromRecord($record, $processingInstructionParameters)`
    creates a configuration from a `tx_crawler_configuration` record. Pass the
    field `processing_instruction_parameters_ts` already parsed from
    TypoScript to an array. The expanded parameters and query strings are
    empty, add them with `withUrls()`.

The listener below adds a URL with `&campaign=winter` for each URL of the
configuration `default`. It is registered by the :php:`#[AsEventListener]`
attribute.

..  literalinclude:: _ModifyCrawlerConfigurationsEventListener.php
    :caption: packages/my_extension/Classes/EventListener/AddCampaignUrlsListener.php
