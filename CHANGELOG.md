# Changelog TYPO3 Crawler

## Crawler 14.0.0-dev

### Added
* Queue entries are processed by the TYPO3 message bus (`AOE\Crawler\Queue\Message\CrawlUrlMessage`, `messenger:consume crawler_high crawler crawler_low`) [#1310](https://github.com/tomasnorre/crawler/issues/1310)
* `AOE\Crawler\Queue\Interface\QueueCallbackInterface` for callbacks in the queue, registered by autoconfiguration
* `AOE\Crawler\Queue\QueueEntryWriter->addCallback()` adds a callback to the queue, optionally with a set id
* Support for PHP 8.6
* Page properties "Exclude from crawling" and "Exclude subpages from crawling" skip a page, or a page and its subpages, in every crawler configuration [#849](https://github.com/tomasnorre/crawler/issues/849)
* `AOE\Crawler\Service\PageRootlineProvider` reads the rootline of a page with the crawler exclusion fields
* `AOE\Crawler\Event\QueueChangeReason` enum, `InvokeQueueChangeEvent->getReason()` returns it
* PSR-14 event `AOE\Crawler\Event\ModifyPageTSconfigEvent` changes the page TSconfig the crawler reads its configurations from
* PSR-14 event `AOE\Crawler\Event\ModifyParameterValuesEvent` changes the values of a parameter of a crawler configuration, fx. to expand your own placeholders
* PSR-14 event `AOE\Crawler\Event\ModifyCrawlerConfigurationsEvent` changes the crawler configurations of a page as `AOE\Crawler\Value\CrawlerConfiguration` objects
* `CrawlerConfiguration::fromRecord()` creates a crawler configuration from a `tx_crawler_configuration` record
* `CrawlerConfiguration->withUrls()` returns a copy of the crawler configuration with the expanded parameters and query strings
* `QueueRepository->saveCrawlResult()` saves the `AOE\Crawler\Value\CrawlResult` of a queue entry

### Changed
* Priority crawling uses the transports `crawler_high`, `crawler` and `crawler_low` (based on `sitemap_priority`) instead of sorting the queue
* The crawl result is stored by `AOE\Crawler\Queue\Handler\CrawlUrlHandler` instead of an event listener
* Re-crawling from the Crawler log dispatches a message instead of crawling within the request
* Translations are delivered as language packs by the TYPO3 translation server, fetch them with `typo3 language:update` or in "Manage Language Packs", otherwise labels are shown in English
* The hook `$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['crawler/class.tx_crawler_lib.php']['expandParameters']` receives `AOE\Crawler\Service\ParameterExpander` as `pObj` instead of `AOE\Crawler\Service\ConfigurationService`
* `AOE\Crawler\Service\PageConfigurationResolver` finds the crawler configurations of pages instead of `CrawlerController`
* `PageConfigurationResolver` requires the `AOE\Crawler\Service\PageTSconfigModifier` in its constructor
* `PageConfigurationResolver` requires the `AOE\Crawler\Service\CrawlerConfigurationModifier` in its constructor
* `ParameterExpander` requires the `TYPO3\CMS\Core\EventDispatcher\EventDispatcher` in its constructor
* `AOE\Crawler\Queue\QueueEntryWriter` writes the URLs of crawler configurations to the queue instead of `CrawlerController`
* The hook `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId']` receives `AOE\Crawler\Service\PageTSconfigModifier` as parent object instead of `AOE\Crawler\Controller\CrawlerController`
* The hook `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls']` receives `AOE\Crawler\Service\CrawlerConfigurationModifier` as parent object instead of `AOE\Crawler\Controller\CrawlerController`
* Callbacks in the queue implement `AOE\Crawler\Queue\Interface\QueueCallbackInterface` instead of a `crawler_execute()` method, and no longer receive the `CrawlerController`
* Callbacks in the queue must be services registered by autoconfiguration, classes that are not services are no longer created with `GeneralUtility::makeInstance()`
* `QueueExecutor->executeQueueItem()` no longer takes the `CrawlerController`
* `AOE\Crawler\Service\PageTreeUrlCollector` collects the URLs of the page tree instead of `CrawlerController`
* `CrawlerController->getPageTreeAndUrls()` is now `PageTreeUrlCollector->collect()`
* `CrawlerController->drawURLs_addRowsForPage()` is now `PageTreeUrlCollector->getQueueRowsForPage()`, it takes the mount point as parameter
* `QueueRepository->getQueueEntriesByQid()` is split into `findQueueEntry()` and `findPendingQueueEntry()`, which only returns entries that are not crawled yet
* `QueueRepository->noUnprocessedQueueEntriesForPageWithConfigurationHashExist()` is now `hasPendingQueueEntriesForPage()` and returns the opposite
* `QueueRepository->getDuplicateQueueItemsIfExists()` is now `findPendingDuplicateQueueIds()` and returns the queue ids as integers
* `QueueRepository->getQueueEntriesForPageId()` is now `findQueueEntriesForPage()`
* `QueueRepository->isPageInQueue()` is now `hasPendingQueueEntriesForPage()` without a configuration hash, it only looks for entries that are not crawled yet
* `AOE\Crawler\Service\PageService` is now `AOE\Crawler\Service\PageSkipReasonResolver`
* `PageService->checkIfPageShouldBeSkipped()` is now `PageSkipReasonResolver->getSkipReason()` and returns `null` instead of `false` if the page is crawled
* `PageService->getExclusionReason()` is now `PageSkipReasonResolver->getExclusionReason()` and returns `null` instead of `false` if the page is not excluded
* The options and results of compiling the URLs are kept in `AOE\Crawler\Queue\CrawlRun`, which `QueueEntryWriter` and `PageTreeUrlCollector` take as parameter instead of keeping them in properties
* `QueueEntryWriter`, `CrawlUrlHandler`, `BuildQueueCommand` and `BackendModuleStartCrawlingController` get the current time from the PSR-20 clock `Psr\Clock\ClockInterface` instead of `time()`
* `QueueEntryWriter` is final
* `ConfigurationService::removeDisallowedConfigurations()` is now `CrawlRun->getSelectedConfigurations()`
* `ConfigurationService->getConfigurationFromPageTS()` is now `getConfigurationsFromPageTS()` and no longer takes the `$res` parameter
* `ConfigurationService->getConfigurationFromDatabase()` is now `addConfigurationsFromDatabase()`
* `QueueEntryWriter->getCurrentTime()` is removed, use `Psr\Clock\ClockInterface`
* `BuildQueueCommand` and `FlushQueueCommand` read their arguments and options with fixed types through the internal `AOE\Crawler\Command\TypedInput` instead of casting them inline
* `AOE\Crawler\Controller\Backend\Helper\RequestHelper` is now `AOE\Crawler\Controller\Backend\Value\TypedRequest`, which wraps the request instead of taking it in static methods
* `AOE\Crawler\Service\UrlService` is now `AOE\Crawler\Service\PageUrlBuilder`
* `UrlService->getUrlFromPageAndQueryParameters()` is now `PageUrlBuilder->buildUrl()`
* `UrlService->compileUrls()` is now `AOE\Crawler\Service\QueryStringCombiner->combine()`, which takes the base query string instead of a list of URLs
* `ConfigurationService` requires the `QueryStringCombiner` instead of the `UrlService` in its constructor
* `BackendModuleScriptUrlService->buildScriptUrl()` is now `BackendModuleUrlBuilder->buildMenuUrl()`
* `AOE\Crawler\Controller\Backend\Helper\UrlBuilder` is now `AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder`
* `UrlBuilder->getBackendModuleUrl()` is now `BackendModuleUrlBuilder->buildModuleUrl()`
* `BackendModuleStartCrawlingController` requires the `BackendModuleUrlBuilder` instead of the `UrlBuilder` in its constructor
* `BackendModuleCrawlerLogController` requires the `BackendModuleUrlBuilder` instead of the `UrlBuilder` in its constructor
* `CrawlerLogRowBuilder` requires the `BackendModuleUrlBuilder` instead of the `UrlBuilder` in its constructor
* `AOE\Crawler\Service\QueueService` is now `AOE\Crawler\Queue\PageEnqueuer`
* `QueueService->addPageToQueue()` is now `PageEnqueuer->enqueue()`, its parameter `$time` is now `$scheduledTime`
* `DataHandlerHook` requires the `PageEnqueuer` instead of the `QueueService` in its constructor
* `AOE\Crawler\QueueExecutor` is now `AOE\Crawler\Queue\QueueExecutor`
* `QueueExecutor->executeQueueItem()` is now `QueueExecutor->executeQueueEntry()`
* `AOE\Crawler\Value\QueueRow` is `final` and `readonly`, all its values are set in the constructor with named arguments
* `QueueRow->urls` is a list of `AOE\Crawler\Value\UrlListEntry` instead of an HTML string
* `QueueRow->parameterConfig` is now `QueueRow->configuredParameters`, a list of strings instead of an HTML string
* `QueueRow->valuesExpanded` is now `QueueRow->expandedParameters`, an `AOE\Crawler\Value\ExpandedParameters` instead of an HTML string
* `QueueRow->parameters` is now `QueueRow->processingInstructionParameters`, an array instead of an HTML string
* The parameters and their values in "Start Crawling" are rendered by Fluid templates instead of PHP
* `InvokeQueueChangeEvent` takes a `QueueChangeReason` and the detailed text in its constructor instead of a `Reason`. `getReasonText()` returns the same values as before
* `QueueEntryWriter` requires the `PageUrlBuilder` instead of the `UrlService` in its constructor
* Integer arguments and options of `crawler:buildQueue` and `crawler:flushQueue`, and integer values of backend module requests, must be numeric, otherwise their default is used, fx. `12abc` is no longer read as `12`
* `BackendModuleUrlBuilder->buildMenuUrl()` throws a `RuntimeException` if the request has no backend route, instead of failing with an error
* `CrawlerInitialization` treats a request without a `frontend.cache.instruction` attribute as cacheable, instead of failing with an error
* The tests use PHPUnit test doubles instead of Prophecy, `phpspec/prophecy-phpunit` is no longer a dev dependency
* Direct requests (`makeDirectRequests`) render the pages within the worker process by handing a request to the TYPO3 frontend application, instead of running `cli/bootstrap.php` in a PHP sub-process [#974](https://github.com/tomasnorre/crawler/issues/974)
* Direct requests report the crawler data of the page (`vars`, `log`, `parameters`) like HTTP requests do, instead of the HTML of the page
* `CrawlStrategyFactory` takes the crawl strategies as a service locator, the `ExtensionConfigurationProvider` is required
* `CrawlerInitialization` requires the `Context` in its constructor
* `FrontendUserAuthenticator` requires the `Context` in its constructor
* `GuzzleExecutionStrategy` requires the `RequestFactory` in its constructor
* `FrontendUserAuthenticator` requires the `ErrorController` in its constructor
* `FrontendUserAuthenticator` requires the `ConnectionPool` instead of a `QueryBuilder` in its constructor
* `ConfigurationService` requires the `TypoScriptStringFactory` in its constructor
* `UrlBuilder::getBackendModuleUrl()` is no longer static, inject `UrlBuilder` to call it
* `UrlBuilder` requires the `UriBuilder` in its constructor
* `BackendModuleLogService` requires the `UrlBuilder` in its constructor
* `BackendModuleLogService->addRows()` takes `$showResultLog` and `$showFeVars` as `bool` instead of `string`
* `BackendModuleLogService->configureContentArray()` takes `$showResultLog` and `$showFeVars` as `bool` instead of `string`
* `AbstractBackendModuleController` requires the `ModuleTemplateFactory` in its constructor
* `BackendModuleStartCrawlingController` requires the `EventDispatcherInterface`, the `UrlBuilder` and the `ModuleTemplateFactory` in its constructor
* `BackendModuleCrawlerLogController` requires the `UrlBuilder` and the `ModuleTemplateFactory` in its constructor
* `BackendModuleCrawlerLogController` requires the `CrawlerLogCsvDownload` instead of the `CsvWriterInterface` in its constructor
* `BackendModuleCrawlerLogController` requires the `CrawlerLogPageTree` instead of the `IconFactory` in its constructor
* `BackendModuleCrawlerLogController` requires the `CrawlerLogMenuBuilder` instead of the `BackendModuleScriptUrlService` in its constructor
* The CSV export of the Crawler log is returned as a download response instead of being sent with `header()`, `echo` and `exit`
* The select boxes of the Start Crawling backend module are rendered by the Fluid partial `Backend/CrawlingSelectBoxes` instead of being built as HTML in `BackendModuleStartCrawlingController`. The template `Backend/ShowCrawlerInformation` receives `configurationOptions`, `crawlingDepth` and `scheduledTime` instead of `selectors`
* `PageService` requires the `EventDispatcher` in its constructor
* `PageService` requires the `PageRootlineProvider` in its constructor
* `QueueRepository` requires the `ConnectionPool` in its constructor
* `QueueRepository` requires the `ExtensionConfigurationProvider` in its constructor
* `ExtensionConfigurationProvider` requires the `ExtensionConfiguration` in its constructor
* `BuildQueueCommand` requires the `ExtensionConfigurationProvider` in its constructor
* `BuildQueueCommand` requires the `ExecModeCrawler` instead of the `CrawlUrlHandler` in its constructor, `ExecModeCrawler` crawls the entries of `--mode exec` right away
* `ConfigurationService` requires the `ExtensionConfigurationProvider` in its constructor
* `PageService` requires the `ExtensionConfigurationProvider` in its constructor
* `ParameterExpander` requires the `ConnectionPool` and the `PageRepository` in its constructor
* `CrawlUrlMessageDispatcher` requires the `ConnectionPool` in its constructor
* `DataHandlerHook` requires the `PageRepository`, `QueueRepository` and `QueueService` in its constructor
* The processing instruction filter of the crawler configurations gets its items from the TCA option `itemsProcessors` with `AOE\Crawler\Tca\ProcessingInstructionItemsProcessor`, instead of the `itemsProcFunc` `TcaUtility->getProcessingInstructions`
* `FlushQueueCommand` requires the `QueueRepository` in its constructor
* `QueueService` requires the `PageRepository` in its constructor
* `UrlService` requires the `ConnectionPool` and the `SiteMatcher` in its constructor
* The extension setting `frontendBasePath` no longer falls back to `config.absRefPrefix`, it defaults to `/`
* `ExtensionConfigurationProvider->getExtensionSettings()` returns the extension settings as `AOE\Crawler\Configuration\ExtensionSettings` with typed properties, missing or invalid settings get the defaults of `ext_conf_template.txt`
* `AfterUrlCrawledEvent->getResult()` returns the crawl result as `AOE\Crawler\Value\CrawlResult` instead of an array with the JSON encoded result in `content`
* `CrawlStrategyInterface->fetchUrlContents()` returns `AOE\Crawler\Value\CrawlResult` instead of an array or `false`
* `QueueExecutor->executeQueueItem()` returns `AOE\Crawler\Value\CrawlResult` instead of an array, `"ERROR"` or `false`
* `CrawlUrlHandler` returns `AOE\Crawler\Value\CrawlResult` or `null` instead of an array, a string or `false`
* `crawler:buildQueue --mode exec` shows a crawl result without crawler data JSON encoded, fx. `null` if the entry was not crawled
* `crawler:buildQueue` reports an invalid page as an error in the console output, it no longer adds a flash message
* `QueueRepository->getQueueEntriesByQid()` returns `AOE\Crawler\Value\QueueEntry` or `null` instead of an array or `false`
* `QueueExecutor->executeQueueItem()` takes `AOE\Crawler\Value\QueueEntry` instead of an array
* `CrawlRun->addQueueEntry()` and `CrawlRun->getQueueEntries()` use `AOE\Crawler\Value\QueueEntry` instead of arrays
* `QueueRepository->getQueueEntriesForPageId()` returns `AOE\Crawler\Value\QueueEntry` objects instead of arrays
* `BackendModuleLogService->addRows()` takes `AOE\Crawler\Value\QueueEntry` objects instead of arrays
* The parameters of queue entries are built and read by `AOE\Crawler\Value\QueueParameters`, their JSON is unchanged
* The queue record of `BeforeQueueItemAddedEvent` holds the fields of `tx_crawler_queue` the crawler knows, columns added by other extensions are left out
* A queue entry whose parameters cannot be read gets the error "The parameters of the queue entry could not be read" as result instead of `"ERROR"`
* Direct requests of a URL without http(s) scheme report the error "Scheme does not match for url" as result instead of no result, and dispatch `AfterUrlCrawledEvent` like other failed requests
* `ConfigurationService` is no longer a public service, get it by constructor injection instead of `GeneralUtility::makeInstance()`
* `PageService` is no longer a public service, get it by constructor injection instead of `GeneralUtility::makeInstance()`
* `QueueService` is no longer a public service, get it by constructor injection instead of `GeneralUtility::makeInstance()`
* `QueueExecutor` is no longer a public service, get it by constructor injection instead of `GeneralUtility::makeInstance()`
* `BackendModuleLogService` is no longer a public service, get it by constructor injection instead of `GeneralUtility::makeInstance()`
* `AOE\Crawler\Service\BackendModuleLogService` is now `AOE\Crawler\Controller\Backend\Helper\CrawlerLogRowBuilder` and is internal
* `BackendModuleLogService->addRows()` is now `CrawlerLogRowBuilder->buildRowsForPage()`
* `BackendModuleLogService->configureContentArray()` is now `CrawlerLogRowBuilder->getRowDefaults()`
* `BackendModuleLogService::STATUS_NOT_CRAWLED` is now `CrawlerLogRowBuilder::STATUS_NOT_CRAWLED`
* `ConfigurationService->getConfigurationsFromPageTS()` returns `AOE\Crawler\Value\CrawlerConfiguration` objects instead of arrays
* `ConfigurationService->addConfigurationsFromDatabase()` takes and returns `AOE\Crawler\Value\CrawlerConfiguration` objects instead of arrays
* The hook `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls']` still works with arrays, but entries of `$params['res']` that are not arrays are removed
* `AfterQueueItemAddedEvent` takes the queue id as integer and the `AOE\Crawler\Value\CrawlResult` in its constructor instead of a field array
* `AfterQueueItemAddedEvent->getQueueId()` returns an integer
* `AfterQueueItemAddedEvent->getFieldArray()` is now `getCrawlResult()` and returns the `CrawlResult`
* `AfterQueueItemAddedEvent->setFieldArray()` is now `setCrawlResult()`, listeners can change the saved result, but no other fields of the queue entry

### Fixed
* The value of a table option keeps its colons, fx. `_WHERE:title = 'a:b'` was cut to `title = 'a`
* A table option given again without a value, fx. `_TABLE:tt_content; _WHERE:hidden = 0; _WHERE`, no longer removes the value given before, so the `_WHERE` filter is kept
* `_ADDTABLE` in a `_TABLE` parameter works with additional tables that have a `uid`, `pid` or language field too, the query failed with "ambiguous column name"
* Clearing the page cache no longer queues the URLs of crawler configurations whose `exclude` setting covers the page, Start Crawling and `crawler:buildQueue` already skipped them
* `RequestHelper::getIntFromRequest()` returns the default for array values in the request, instead of `1`
* Clearing the page cache queues the URLs of all crawler configurations of the page again, configurations without a processing instruction were skipped once an extension registered processing instructions
* Crawler configuration records restricted to backend groups are available to non-admin users in these groups again
* Export every log entry in the crawler log CSV
* Build the page tree of excluded pages only once per page and depth, the cache was never filled
* Keep the selected set in the crawler log when changing a filter, the set id was never read from the request
* Show each URL of a configuration on its own line in Start Crawling and in `crawler:buildQueue`, the URL list was shown with its HTML tags and an escaped `&` as `&amp;`
* `crawler:buildQueue --mode exec` no longer lists every URL with "(URL already existed)"
* List `crawler:buildQueue` and `crawler:flushQueue` in `typo3 list`, they were registered a second time as aliases of themselves
* Install the DDEV devbox again, it upgrades PHP to the latest patch version from deb.sury.org, `roave/security-advisories` blocked the install on the outdated PHP of the DDEV image
* The crawler log shows queue entries with the result `"ERROR"` (parameters that could not be read) instead of failing with a `TypeError`
* Crawler configurations with a numeric name, fx. `123`, can be selected in "Start Crawling" and with `crawler:buildQueue --conf`, they were always dropped
* The crawler log only shows the details of a queue entry, and only re-crawls it, if the backend user may see the page of the entry, like the list of log entries does

### Deprecated
* Hook `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId']`, use the PSR-14 event `AOE\Crawler\Event\ModifyPageTSconfigEvent`
* Hook `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls']`, use the PSR-14 event `AOE\Crawler\Event\ModifyCrawlerConfigurationsEvent`
* Hook `$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['crawler/class.tx_crawler_lib.php']['expandParameters']`, use the PSR-14 event `AOE\Crawler\Event\ModifyParameterValuesEvent`
* Setting `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype']`, skip the pages with a listener of the PSR-14 event `AOE\Crawler\Event\ModifySkipPageEvent`
#### Classes
#### Functions & Properties

### Removed
* Command `crawler:processQueue`, use `messenger:consume crawler_high crawler crawler_low`
* Backend module "Process" view and AJAX route `crawler_process_status`
* `AOE\Crawler\Utility\MessageUtility`, the backend modules use `ModuleTemplate->addFlashMessage()`
* `AOE\Crawler\Utility\TcaUtility`, replaced by `AOE\Crawler\Tca\ProcessingInstructionItemsProcessor`
* Service `queryBuilder.tx_crawler_queue`, use `ConnectionPool->getQueryBuilderForTable('tx_crawler_queue')`
* `QueueRepository->update()`, use `saveCrawlResult()` or `markAsCrawled()`
* `DataHandlerHook->getQueueRepository()`
* `DataHandlerHook->getQueueService()`
* `DataHandlerHook->getPageRepository()`
* `ConfigurationService->expandExcludeString()`, use `ExcludeStringExpander->expand()`
* `AOE\Crawler\Domain\Model\Reason`, `InvokeQueueChangeEvent` takes a `QueueChangeReason` instead
* `Reason::REASON_DEFAULT`, it was never used
* `Reason::REASON_GUI_SUBMIT`, use `QueueChangeReason::BackendModule`
* `Reason::REASON_CLI_SUBMIT`, use `QueueChangeReason::Command`
* `QueueRow->setPageTitleHTML()`, use the constructor of `QueueRow`
* `QueueRow->setMessage()`, use the constructor of `QueueRow`
* `QueueRow->setConfigurationKey()`, use the constructor of `QueueRow`
* `QueueRow->setParameterConfig()`, use the constructor of `QueueRow`
* `QueueRow->setValuesExpanded()`, use the constructor of `QueueRow`
* `QueueRow->setUrls()`, use the constructor of `QueueRow`
* `QueueRow->setOptions()`, use the constructor of `QueueRow`
* `QueueRow->setParameters()`, use the constructor of `QueueRow`
* `AOE\Crawler\Service\BackendModuleScriptUrlService`, use `AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder`
* Table `tx_crawler_process` and columns `process_id`, `process_id_completed`, `process_scheduled` of `tx_crawler_queue`
* Extension settings `sleepTime`, `sleepAfterFinish`, `countInARun`, `processLimit`, `processMaxRunTime`, `purgeQueueDays`, `processDebug`, `processVerbose`
* Hooks `cli_hooks` and `refresh_hooks`
* TYPO3 13 Support [@tomasnorre](https://github.com/tomasnorre)
* Translated XLIFF files (`Resources/Private/Language/<lang>.*.xlf`, including the Crowdin In-Context pseudo-language `t3`), use the language packs instead
* `ext_emconf.php`, the extension metadata (version, `providesPackages`) is read from `composer.json` [Deprecation #108345](https://docs.typo3.org/permalink/changelog:deprecation-108345-1774126701@14.3)
* Dependency `beberlei/assert`
* Bundled libraries in `Resources/Private/Php/Libraries` and the Composer script `extension-create-libs`, non-Composer installations use the libraries TYPO3 ships
* `cli/bootstrap.php` and `cli/conf.php`, direct requests render the pages within the worker
* Extension settings `phpBinary` and `phpPath`, direct requests need no PHP binary
* Label `message.phpBinaryNotFound`

#### Classes
* `AOE\Crawler\Command\ProcessQueueCommand`
* `AOE\Crawler\Controller\Backend\Helper\ResultHandler`, use `AOE\Crawler\Value\CrawlResult`
* `AOE\Crawler\Controller\Ajax\ProcessStatusController`
* `AOE\Crawler\Controller\Backend\BackendModuleCrawlerProcessController`
* `AOE\Crawler\Controller\CrawlerController`, use `AOE\Crawler\Service\PageTreeUrlCollector`
* `AOE\Crawler\Crawler`
* `AOE\Crawler\CrawlStrategy\SubProcessExecutionStrategy`, use `AOE\Crawler\CrawlStrategy\FrontendSubRequestExecutionStrategy`
* `AOE\Crawler\Domain\Model\Configuration`
* `AOE\Crawler\Domain\Model\ProcessCollection`
* `AOE\Crawler\Domain\Model\Process`
* `AOE\Crawler\Domain\Model\Queue`
* `AOE\Crawler\Domain\Repository\ProcessRepository`
* `AOE\Crawler\EventListener\AfterQueueItemAddedEventListener`
* `AOE\Crawler\Exception\CommandNotFoundException`
* `AOE\Crawler\Exception\CrawlerObjectException`
* `AOE\Crawler\Exception\ExtensionSettingsException`
* `AOE\Crawler\Exception\NoIndexFoundException`
* `AOE\Crawler\Exception\ProcessException`
* `AOE\Crawler\Exception\TimeStampException`
* `AOE\Crawler\Helper\Sleeper\*`
* `AOE\Crawler\Hooks\CrawlerHookInterface`
* `AOE\Crawler\Hooks\ProcessCleanUpHook`
* `AOE\Crawler\Process\*`
* `AOE\Crawler\Service\BackendModuleLinkService`
* `AOE\Crawler\Service\ProcessInstructionService`, use `CrawlRun->isProcessingInstructionFilterSelected()`
* `AOE\Crawler\Service\ProcessService`
* `AOE\Crawler\Service\UserService`
* `AOE\Crawler\Utility\HookUtility`
* `AOE\Crawler\Utility\PhpBinaryUtility`
* `AOE\Crawler\Value\CrawlAction`

#### Functions & Properties
* `ExtensionConfigurationProvider->getExtensionConfiguration()`
* `CrawlerController->readUrl()`
* `CrawlerController->readUrlFromArray()`
* `CrawlerController->drawURLs_PIfilter()`
* `CrawlerController->processID`
* `CrawlerController->addQueueEntry_callBack`
* `CrawlerController->setMaximumUrlsToCompile()`
* `CrawlerController->maximumUrlsToCompile`
* `CrawlerController->setExtensionSettings()`
* `CrawlerController` no longer implements `LoggerAwareInterface`, it never logged anything
* `CrawlerController->injectCrawlUrlMessageDispatcher()`
* `CrawlerController->getPageService()`
* `CrawlerController->getUrlsForPageRow()`
* `CrawlerController->getUrlsForPageId()`
* `CrawlerController->getPageTSconfigForId()`
* `CrawlerController->getConfigurationsForBranch()`
* `CrawlerController->urlListFromUrlArray()`
* `CrawlerController->addUrl()`
* `CrawlerController->getCurrentTime()`
* `CrawlerController->setID`
* `CrawlerController->registerQueueEntriesInternallyOnly`
* `CrawlerController->queueEntries`
* `CrawlerController->urlList`
* `CrawlerController->extensionSettings`
* `CrawlerController->MP`
* `AbstractBackendModuleController->checkPhpBinaryForDirectRequests()`
* `AbstractBackendModuleController->setExtensionSettings()`
* `AbstractBackendModuleController->extensionSettings`
* `QueueRepository`: all process related methods, `getUnprocessedItems()`, `countAllPendingItems()`, `countAllAssignedPendingItems()`, `cleanupQueue()`, `fetchRecordsToBeCrawled()`
* `BackendModuleCrawlerLogController->setQueryBuilder()`, the crawler log reads queue entries with `QueueRepository`
* `BackendModuleStartCrawlingController->setEventDispatcher()`
* `GuzzleExecutionStrategy->getResponse()`

## Crawler 13.0.1
Crawler 13.0.1 was released on October 23rd, 2026

### Fixed
* Add missing Resources/Private/Php/Library files, due to issues in TER Uploader

## Crawler 13.0.0
Crawler 13.0.0 was released on October 12th, 2026

### Added
* PHP 8.5 Support [@tomasnorre](https://github.com/tomasnorre)
* TYPO3 14 Support [@tomasnorre](https://github.com/tomasnorre)

### Changed
* Updated symfony-components dependencies to ^7.2
* Updated PHPUnit to ^11.5
* sitemap_priority is no longer added from crawler, only when typo3-cms/seo is installed [@tomasnorre](https://github.com/tomasnorre)
* Switched to NormalizedParams in SubProcessExecutionStrategy [@tomasnorre](https://github.com/tomasnorre)
* Replace deprecated applicationData with request attributes [@tomasnorre](https://github.com/tomasnorre)
* Set composer description to TYPO3-expected value [@jonaseberle](https://github.com/jonaseberle)

### Fixed
* Keep QueryParams on Refresh in Log Module [@tomasnorre](https://github.com/tomasnorre)
* Switch to GroupResolver for beGroups [@tomasnorre](https://github.com/tomasnorre)
* Replace deprecated TSFE with frontend page information [@ghermens](https://github.com/ghermens)
* Forward-ported switch to json [@jonaseberle](https://github.com/jonaseberle)

### Removed
* PHP 8.1 Support [@tomasnorre](https://github.com/tomasnorre)
* TYPO3 12 LTS Support [@tomasnorre](https://github.com/tomasnorre)
* Remove CodeCeption Tests and its dependencies [@tomasnorre](https://github.com/tomasnorre)
* Remove pageVeto in PageService [@tomasnorre](https://github.com/tomasnorre)
* Pollable processing instructions  [@tomasnorre](https://github.com/tomasnorre)

#### Classes
* JsonCompatibilityConverter

## Crawler 12.0.11
Crawler 12.0.11 was released on May 11th, 2026

### Security
* Switch from serialize to json_encode [@tomasnorre](https://github.com/tomasnorre)

## Crawler 12.0.10
Crawler 12.0.10 was released on October 28th, 2025

### Added
* Extract error information in SubProcess crawl strategy [@cweiske](https://github.com/cweiske)
* Expose error when crawl response has not X-T3Crawler-Meta header [@cweiske](https://github.com/cweiske)
* RequestHelper to more some of the logic for fetching value from request [@tomasnorre](https://github.com/tomasnorre)
* Automatic reload process status without page reload [@tomasnorre](https://github.com/tomasnorre)

### Changed
* ProcessCleanUpHook is split into more classes to strive for seperations of concerns [@tomasnorre](https://github.com/tomasnorre)

### Fixed
* Set guzzle connect timeout to 5 seconds [@cweiske](https://github.com/cweiske)
* Prevent warning when guzzle crawl requests return errors [@cweiske](https://github.com/cweiske)

## Crawler 12.0.9
Crawler 12.0.9 was released on August 21st, 2025

### Added
* Document setup for indexed_search + crawler [@cweiske](https://github.com/cweiske)

### Fixed
* Fix usage of no_cache in CrawlerInitialization [@luisbecker-gh](https://github.com/luisbecker-gh)
* Ensure that pages are added to queue on clear page cache [@tomasnorre](https://github.com/tomasnorre)
* Ensure that selections are kept in Crawler Start module, when Updating URLs [@tomasnorre](https://github.com/tomasnorre)
* Ensure that pageRow['uid'] is set or return with skipMessage [@tomasnorre](https://github.com/tomasnorre)
* Back link in Crawler Log after visiting details about Queue Item [@tomasnorre](https://github.com/tomasnorre)

## Crawler 12.0.8
Crawler 12.0.8 was released on May 23rd, 2025

### Fixed
* Ensure that correct typo3 binary is returned in non-composer installations
* Adjust path in cli/bootstrap.php to match new folder structure of where extensions are installed
* Don't wrap empty HTML in table-tag to ensure valid HTML
* Fix crawling of mount pages
* Fix indexing of cached pages when "disableFrontendIndexing" is active [@cweiske](https://github.com/cweiske)

## Crawler 12.0.7
Crawler 12.0.7 was released on January 27th, 2025

### Added
* Support for PHP 8.4

## Crawler 12.0.6
Crawler 12.0.6 was released on January 23rd, 2025

### Added
* Support for TYPO3 13 LTS

### Changed
* ProcessRepository doesn't extend from TYPO3\CMS\Extbase\Persistence\Repository anymore
* QueueRepository doesn't extend from TYPO3\CMS\Extbase\Persistence\Repository anymore
* PageRepository::DOKTYPE_RECYCLER is removed from disallowedDoctypes in PageService for TYPO3 13 LTS

## Crawler 12.0.5
Crawler 12.0.5 was released on January 20th, 2025

### Added
* Possibility to flush all processes from the backend module in process view
* Information when page does not exists when crawler:buildQueue command is called from cli

### Changed
* Disallow DOKTYPE_BE_USER_SECTION to be crawled
* CrawlerCsvWriter::CARRIAGE_RETURN constant is now private

### Fixed
* Prevent exception `Truncated incorrect DECIMAL value` in `crawler:processQueue` [@xyng](https://github.com/xyng)
* Typecast PageTS Crawler Configuration `force_ssl` to `int`
* Use proper pid's in EXT:news docs code example

### Deprecated

#### Classes
* CrawlerObjectException
* TimeStampException

#### Functions & Properties
* CrawlerController->addQueueEntry_callBack()

## Crawler 12.0.4
Crawler 12.0.4 was released on June 13th, 2024

### Changed

* Update composer dependencies

### Fixed

* Check queueRec before usages to avoid php-errors

## Crawler 12.0.3

Crawler 12.0.3 was released on May 30th, 2024

### Fixed

* CI is fixed for automated TER uploaded

## Crawler 12.0.2

Crawler 12.0.2 was released on May 29th, 2024

### Fixed

* Updated composer.json to have `prepare-release` to enable installations on non-composer projects

## Crawler 12.0.1

Crawler 12.0.1 was released on May 29th, 2024

### Fixed

* Prevent undefined array key uid and username in FrontendUserAuthentication

## Crawler 12.0.0

Crawler 12.0.0 was released on April 21st, 2024

### Added

* AbstractBackendModuleController
* BackendModuleController
* BackendModuleCrawlerLogController
* BackendModuleCrawlerProcessController
* BackendModuleStartCrawlingController
* Support for PHP 8.2
* Support for PHP 8.3

### Changed

* !!! Switch constants in ProcessQueueCommand from public to private
* !!! Add interface to CrawlStrategy filename
* !!! Switch getExtensionIcon() in TcaUtility from protected to private
* !!! Add Type Hints for id parameters on RequestForm Render method
* !!! Switch runPollSuccessHooks() in CrawlerInitialization from protected to private
* !!! Switch isRequestHashMatchingQueueRecord() in FrontendUserAuthenticator from protected to private
* !!! CrawlerHookInterface doesn't take a CrawlerController as input anymore
* !!! ResultHandler moved to Controller/Backend/Helper
* !!! UrlBuilder moved to Controller/Backend/Helper
* !!! Mark all classes @internal that are not already marked as internal

### Fixed

* If indexed_search is installed activate procInstructions for indexed_search
* Avoid deprecations in PHP 8.2
* Prevent undefined array key uid and username in FrontendUserAuthentication
* Fix loading middleware order to make forced indexing work again [@cweiske](https://github.com/cweiske)
* Change tense in flush command message [@cweiske](https://github.com/cweiske)
* Ensure that directory for lock file for enabling/disabling crawler exits
* Add missing class for checkboxes for LogModule

### Deprecated

#### Classes

#### Functions & Properties

* CrawlerController->drawURLs_PIfilter()

### Removed

* Obsolete columns (first and last time) from Process Overview
* !!! Remove constructor form RequestFormInterface
* !!! Support for TYPO3 10
* !!! Support for TYPO3 11 (Only in main branch, v12.0.0)
* !!! PHP support for `<8.0`
* !!! PHP support for `<8.1` (Only in main branch, v12.0.0)
* Remove CLI_hooks from ProcessQueueCommand
* !!! ClassAliasMap & LegacyClassesForIde Migrations
* !!! Remove Symfony Components `<6.4` from composer.json

#### Classes

* !!! AbstractCommandTests
* !!! IndexedSearchCrawlerHook
* !!! CrawlerApi
* !!! IndexedSearchCrawlerFilesHook
* !!! BackendModule
* !!! AbstractRequestForm
* !!! LogRequestForm
* !!! RequestFormFactory
* !!! RequestFormInterface
* !!! StartRequestForm
* !!! MultiProcessRequestForm
* !!! BackendUtility

#### Functions & Properties

* !!! CrawlerController->modMenu()
* !!! ConfigurationRepository->getCrawlerConfigurationRecords()
* !!! ConfigurationService->getUrlService()
* !!! FrontendUserAuthenticator->queueRepository
* !!! ProcessRepository->countActive()
* !!! ProcessRepository->findByProcessId()
* !!! ProcessRepository->getLimitFromItemCountAndOffset()
* !!! ProcessQueueCommandTest->queueRepository
* !!! QueueRepository->isPageInQueueTimed()
* !!! QueueRepository->getAvailableSets()
* !!! QueueRepository->countAllUnassignedPendingItems()
* !!! QueueRepository->countPendingItemsGroupedByConfigurationKey()
* !!! QueueRepository->getSetIdWithUnprocessedEntries()
* !!! QueueRepository->getTotalQueueEntriesByConfiguration()
* !!! QueueRepository->getLastProcessedEntriesTimestamps()
* !!! QueueRepository->getLastProcessedEntries()
* !!! QueueRepository->getPerformanceData()
* !!! QueueRepository->findByQueueId()


## Crawler 11.0.15

Crawler 11.0.15 was released on May 20th, 2026

### Changed
* Disabled automatic deployment to TYPO3 Extension Repository

## Crawler 11.0.14

Crawler 11.0.14 was released on May 20th, 2026

### Fixed
* Installation for non-composer projects [@tomasnorre](https://github.com/tomasnorre)

## Crawler 11.0.13

Crawler 11.0.13 was released on May 18th, 2026

### Security
* Switch from serialize to json_encode [@tomasnorre](https://github.com/tomasnorre)

## Crawler 11.0.12

Crawler 11.0.12 was released on March 23rd, 2026

### Added
* Extract error information in SubProcess crawl strategy [@cweiske](https://github.com/cweiske)

### Fixed
* "Scheduled" and "Run-time" column values in backend log [cweiske](https://github.com/cweiske)
* Clear page cache before crawling [cweiske](https://github.com/cweiske)
## Crawler 11.0.11

Crawler 11.0.11 was released on January 20th, 2025

### Fixed
* Fixed query building when using _ADDTABLE parameter [@hawkeye1909](https://github.com/hawkeye1909)
* Typecast PageTS Crawler Configuration `force_ssl` to `int`
* Catch E_WARNING when unserialize() fails [cweiske](https://github.com/cweiske)

## Crawler 11.0.10

Crawler 11.0.10 was released on July 4th, 2024

### Fixed

* Check queueRec before usages to avoid php-errors

## Crawler 11.0.9

Crawler 11.0.9 was released on May 30th, 2024

### Fixed

* Updated composer.json to have prepare-release to enable installations on non-composer projects

## Crawler 11.0.8

Crawler 11.0.8 was released on May 22nd, 2024

### Fixed

* Fix loading middleware order to make forced indexing work again [@cweiske](https://github.com/cweiske)
* Avoid deprecations in PHP 8.2
* Ensure that directory for lock file for enabling/disabling crawler exits

## Crawler 11.0.7

Crawler 11.0.7 was released on November 18th, 2022

### Fixed

* Ensure that array key is set before used in BuildQueueCommand (PHP 8.1)

## Crawler 11.0.6

Crawler 11.0.6 was released on November 12th, 2022

### Fixed

* Zip extension with PHP 7.4 builds instead of PHP 8.1

## Crawler 11.0.5

Crawler 11.0.5 was released on November 11th, 2022

### Fixed

* If indexed_search is installed activate procInstructions for indexed_search
* Ensure undefined indexes is not throwing a warning in PHP 8

## Crawler 11.0.4

Crawler 11.0.4 was released on February 11th, 2022

### Fixed

* Crawler could not index frontend because of trustedHostPattern mismatch
* Fatal PHP error is thrown in the backend crawler log
* Prevent buildQueue from creating entries for non-localized pages
* CrawlerController checking if URL is correct ObjectType fixed

### Deprecated

#### Functions & Properties

* ConfigurationRepository->getCrawlerConfigurationRecords()
* ProcessRepository->findByProcessId()
* QueueRepository->countAllUnassignedPendingItems()
* QueueRepository->countPendingItemsGroupedByConfigurationKey()
* QueueRepository->getSetIdWithUnprocessedEntries()
* QueueRepository->getTotalQueueEntriesByConfiguration()
* QueueRepository->getLastProcessedEntriesTimestamps()
* QueueRepository->getLastProcessedEntries()
* QueueRepository->getPerformanceData()
* QueueRepository->isPageInQueueTimed()
* QueueRepository->getAvailableSets()
* QueueRepository->findByQueueId()

## Crawler 11.0.3

Crawler 11.0.3 was released on January 28th, 2022

### Added

* PHP 8.1 compatibility

### Fixed

* PHP8 undefined array key when creating/updating/saving configuration record
* RestrictedPages is getting crawled when Crawler Configuration contains the belonging UserGroup

## Crawler 11.0.2

Crawler 11.0.2 was released on January 11th, 2022

### Added

* Docs: Troubleshooting - Site based baseVariants not used
* Docs: Example on how to exclude pages recursively from being crawled
* Docs: Respecting Categories in News to prevent double indexing
* Docs: Set correct main branch name

### Fixed

* DateTime parse error in backend module when displaying log
* PHP8 undefined array keys in CrawlerController, ConfigurationService and middlewares
* Text not displayed in confirm dialog in backend module

## Crawler 11.0.1

Crawler 11.0.1 was released on November 1st, 2021

### Changed

* Use more expressive message for excluded doktypes when building queue

### Fixed

* Set `result_data` back to `json_encode($result)` to ensure correct result handling in backend
* Removes QueueRepository from FrontendUserAuthenticator Middleware, to ensure FE plugins can be rendered
* PHP 8.0 compatibility problems. Undefined indexes resolved
* Change requests to write to Header to ensure StaticFileCache is working
* Switched back to fetch() instead of fetchAssociative() to keep support for legacy TYPO3 installations
* Crawler Status on direct requests showing correct statuses again

## Crawler 11.0.0

Crawler 11.0.0 was released on October 22nd, 2021

### Added

* Support for TYPO3 11 LTS
* PHP 8.0 Support
* Display error messages in buildQueue command in CLI
* PSR-14 ModifySkipPageEvent
* PSR-14 AfterUrlCrawledEvent
* PSR-14 InvokeQueueChangeEvent
* PSR-14 AfterUrlCrawledEvent
* PSR-14 BeforeQueueItemAddedEvent
* PSR-14 AfterQueueItemAddedEvent

### Changed

* !!! CrawlerController->drawURLs_addRowsForPage() is now returning an array instead of HTML-string
* !!! CrawlerController->getPageTreeAndUrls() is now returning an array instead of HTML-string

### Fixed

* Add Process button isn't shown when no entries in queue
* Calculating the typo3 cli path based on composer is active

### Deprecated

* pageVeto-hook is marked as deprecated, will be removed in 13.0

#### Classes

#### Functions & Properties

### Removed

* Support for TYPO3 9
* PHP support for `<7.4`
* SignalSlotUtility::SIGNAL_URL_CRAWLED
* SignalSlotUtility::SIGNAL_INVOKE_QUEUE_CHANGE
* SignalSlotUtility::SIGNAL_URL_ADDED_TO_QUEUE
* SignalSlotUtility::SIGNAL_DUPLICATE_URL_IN_QUEUE
* SignalSlotUtility::SIGNAL_QUEUEITEM_PREPROCESS
* SignalSlotUtility::SIGNAL_QUEUEITEM_POSTPROCESS
* SignalSlotUtility::SIGNAL_QUEUE_ENTRY_FLUSH

#### Classes

* SignalSlotUtility

#### Functions & Properties

* CrawlerController->accessMode
* CrawlerController->processFilename
* CrawlerController->compileUrls()
* CrawlerController::cleanUpOldQueueEntries()
* CrawlerController->CLI_buildProcessId()
* CrawlerController->CLI_checkAndAcquireNewProcess()
* CrawlerController->CLI_debug()
* CrawlerController->CLI_releaseProcesses()
* CrawlerController->CLI_run()
* CrawlerController->CLI_runHooks()
* CrawlerController->expandExcludeString()
* CrawlerController->getAccessMode()
* CrawlerController->getLogEntriesForPageId()
* crawlerController::getLogEntriesForSetId()
* CrawlerController->getLogEntriesForPageId()
* CrawlerController::flushQueue()
* CrawlerController->setAccessMode()
* CrawlerController->getDisabled()
* CrawlerController->setDisabled()
* CrawlerController->getProcessFilename()
* CrawlerController->setProcessFilename()
* CrawlerController->getDuplicateRowsIfExist()
* CrawlerController->checkIfPageShouldBeSkipped()
* CrawlerController->swapIfFirstIsLargerThanSecond()
* CrawlerController->expandParameters()
* FlushQueueCommand --page parameter is removed
* Process->getTimeForFirstItem()
* Process->getTimeForLastItem()
* ProcessService->queueRepository
* ProcessService->crawlerController
* ProcessService->countInARun
* ProcessService->processLimit
* ProcessService->verbose
* ProcessService->multiProcess()
* ProcessService->reportItemStatus()
* ProcessService->startRequiredProcesses()
* QueueRepository->countUnprocessedItems()
* QueueRepository->countAllByProcessId()

## Crawler 10.0.3

Crawler 10.0.2 was released on September 29th, 2021

### Fixed

* Avoid empty mountpoint parameter in URL when building the queue
* Add description to crawler:commands for TYPO3 10+

## Crawler 10.0.2

Crawler 10.0.2 was released on September 16th, 2021

### Added

* Replace in composer for aoepeople/crawler

### Changed

* Changed composer package name to tomasnorre/crawler

## Crawler 10.0.1

Crawler 10.0.1 was released on August 27th, 2021

### Fixed

* Exclude Pages in Crawler configs accepts e.g. `6+3` again, page id 6 & depth 3

## Crawler 10.0.0

Crawler 10.0.0 was released on August 3rd, 2021

### Added

* Added information about indexed_search money pool

### Fixed

* Add processId to finished QueueEntries to ensure the process will be seen as successful instead of cancelled.
* Fix type error when exclude subcfg is not defined
* Sites/URLs get crawled but not indexed [@twestner](https://github.com/twestner)

### Removed

#### Classes

#### Functions & Properties

* CrawlerController->tableName
* ConfigurationRepository->tableName
* ProcessRepository->tableName
* QueueRepository->tableName

## Crawler 9.2.6

Crawler 9.2.6 was released on July 14th, 2021

### Fixed

* Added missing symfony/polyfill-php80 to non-composer versions

## Crawler 9.2.5

Crawler 9.2.5 was released on May 28th, 2021

### Added

* Added Troubleshooting information about Crawler Module
* Added PageService

### Changed

* Switch to Constants for Repository TableNames
* Use ConfigurationRepository function instead of queries in CrawlerController
* Following classes are marked as internal
    * Backend/BackendModule.php
    * Backend/Helper/ResultHandler.php
    * Backend/Helper/UrlBuilder.php
    * Configuration/ExtensionConfigurationProvider.php
    * ContextMenu/ItemProvider.php
    * Converter/JsonCompatibilityConverter.php
    * Crawler.php
    * Domain/Model/Configuration.php
    * Domain/Model/Process.php
    * Domain/Model/ProcessCollection.php
    * Domain/Model/Queue.php
    * Domain/Model/Reason.php
    * Domain/Repository/ConfigurationRepository.php
    * Domain/Repository/ProcessRepository.php
    * Domain/Repository/QueueRepository.php
    * Hooks/DataHandlerHook.php
    * Hooks/ProcessCleanUpHook.php
    * QueueExecutor.php
    * Service/ConfigurationService.php
    * Service/ProcessService.php
    * Service/QueueService.php
    * Service/UrlService.php
    * Service/UserService.php
    * Service/ProcessService.php
    * Utility/BackendUtility.php
    * Utility/HookUtility.php
    * Utility/MessageUtility.php
    * Utility/PhpBinaryUtility.php
    * Utility/TcaUtility.php
    * Value/CrawlAction.php
    * Value/QueueFilter.php
    * Writer/FileWriter/CsvWriter/CrawlerCsvWriter.php

### Fixed

* Date parsing for immediate queue entries

### Deprecated

#### Classes

#### Functions & Properties

* CrawlerController->checkIfPageShouldBeSkipped()
* CrawlerController->CLI_buildProcessId()
* CrawlerController->CLI_checkAndAcquireNewProcess()
* CrawlerController->CLI_run()
* CrawlerController->compileUrls()
* CrawlerController->expandExcludeString()
* CrawlerController->expandParameters()
* CrawlerController->swapIfFirstIsLargerThanSecond()

## Crawler 9.2.4

Crawler 9.2.4 was released on April 9th, 2021

### Fixed

* Date parsing for immediate queue entries

## Crawler 9.2.3

Crawler 9.2.3 was released on March 29th, 2021

###Changed

* Default fields in `tx_crawler_configuration` are remove from `ext_table.sql` as they are obsolete, will be added from
  TCA

###Fixed

* Removed required for `processing_instruction_filter` in `tx_crawler_configuration`

## Crawler 9.2.2

Crawler 9.2.2 was released on January 26th, 2021

### Added

* AccessService::hasGroupAccess()

### Deprecated

#### Functions & Properties

* CrawlerController->CLI_releaseProcesses()
* CrawlerController->hasGroupAccess()

### Fixed

* buildQueue with `--mode exec` resulted in a 503
* Set content in `fetchUrlContents()` to false if null, to prevent serializing from failing

## Crawler 9.2.1

Crawler 9.2.1 was released on December 27th, 2020

### Changed

* Moved HTML from the LogRequestForm->drawLog_addRows() to Fluid-template
* Extended the Example for PageTS Configuration

### Deprecated

#### Functions & Properties

* SignalSlotUtility->emitSignal()

#### Classes

* SignalSlotUtility

### Fixed

* PageTS Crawler configurations (broken since 9.1.3)

## Crawler 9.2.0

Crawler 9.2.0 was released on December 22nd, 2020

### Added

* Add support for TYPO3 11.0

### Deprecated

#### Classes

* CrawlerApi

## Crawler 9.1.5

Crawler 9.1.5 was released on December 19th, 2020

### Added

* Error-Handling when Page 0 is used for crawler:buildQueue

### Changed

* Removed all references to cHash as it is not used anymore.

### Deprecated

#### Functions & Properties

* CrawlerController->getLogEntriesForPageId()
* CrawlerController->CLI_runHooks()
* QueueRepository->countAllByProcessId()
* QueueRepository->countUnprocessedItems()
* FlushQueueCommand --page option

### Fixed

* Typecasting port number in cli/bootstrap to have processQueue working with non-standard ports
* Flush entire queue works again
* Check if PageRow['uid'] is integer before handing it on to next function

## Crawler 9.1.4

Crawler 9.1.4 was released on November 27th, 2020

### Changed

* IndexedSearchCrawlerHook::class is marked as deprecated and will be removed when dropping support for TYPO3 9LTS and
  10LTS

### Deprecated

#### Classes

* IndexedSearchCrawlerHook

#### Functions & Properties

* CrawlerController->getDuplicateRowsIfExist()

### Fixed

* Auto-loading for non-composer projects fixed

## Crawler 9.1.3

Crawler 9.1.3 was released on November 20nd, 2020

### Added

* QueueFilter to operate with Object instead of string/arrays

### Deprecated

#### Classes

#### Functions & Properties

* BackendModule->modMenu()
* CrawlerController->CLI_debug()
* CrawlerController->getAccessMode()
* CrawlerController->setAccessMode()
* CrawlerController->getDisabled()
* CrawlerController->setDisabled()
* CrawlerController->getProcessFilename()
* CrawlerController->setProcessFilename()
* CrawlerController->accessMode
* CrawlerController->processFilename

### Changed

* Updated Rector, PHPStan, ECS for better static code analysis
* BackendModule is splittet into smaller classes to improve readability and maintainability
* Crawler Class added, this can be used to check whether the crawler is enabled or disabled

### Fixed

* aoe/crawler/initialization (middleware) is moved to before typo3/cms-core/normalizedParams to have crawler being "
  last" in middleware chain

## Crawler 9.1.2

Crawler 9.1.2 was released on November 7th, 2020

### Added

* Progress bar to the `crawler:buildQueue` command output when using with `--mode exec`
* Improve documentation about proper crawler configuration for user with _Website Usergroups_

### Fixed

* Detailed process views is callable again
* Makes sure the QueueRepository is always set when needed in Domain/Model/Process
* Crawling with FE-Groups is correct initialized with both TYPO3 9 & 10

## Crawler 9.1.1

Crawler 9.1.1 was released on October 17th, 2020

### Added

* Documentation example for ext:news
* CrawlStrategyFactory to move logic out of the QueueExecutor

### Deprecated

#### Functions & Properties

* ProcessRepository->countActive()
* ProcessRepository->getLimitFromItemCountAndOffset()
* CrawlerController->getUrlFromPageAndQueryParameters()

### Changed

* UrlService->getUrlFromPageAndQueryParameters() moved from CrawlerController

### Fixed

* Frontend User initialization with UserGroups for crawling protected pages
* Making sure PageUid added with ExcludeString is kept as integers
* Instantiation of ProcessRepository and QueueRepository change to GeneralUtility::makeInstance
* Ensure that DataHandlerHook will not add pages to queue that does not exist

## Crawler 9.1.0

Crawler 9.1.0 was released on August 2nd, 2020

### Added

* Adds light red background color + icons to crawler log rows with errors
* Crawler processing by page priority
* Automatically adding pages being edited or a page caches is cleared to the crawler queue

## Crawler 9.0.3

Crawler 9.0.2 was released on July 20th, 2020

### Added

* Added more information into [CONTRIBUTING.md](CONTRIBUTING.md) about development using container

### Fixed

* Load crawler initialization before TSFE rendering preparation

## Crawler 9.0.2

Crawler 9.0.2 was released on July 13th, 2020

### Added

* Update specific doktypes for skipping page
* Configure commands in Services.yaml for TYPO3 v10
* Tests for BackendModule
* Add index for tx_crawler_queue.scheduled table field
* Support for Symfony console 5
* Add example for pageVeto hook in documentation

### Changed

* Group TCA in tabs and add descriptions to fields

### Fixed

* Handle empty response when fetching URL
* Set default value when procInstrFilter is not defined

## Crawler 9.0.1

Crawler 9.0.1 was released on May 11th, 2020

### Added

* Documentation on how to use the Crawler for cache warmup during deployments
* Add better error handling to getPhpBinary + More tests for getPhpBinary
* Add SonarCloud to Pipeline
* More tests for QueryRepository
* More tests for ProcessRepository

### Changed

* Switched locallang.xml to xlf for crowdin support
* Corrected typos in Documentation and signals
* Cleanup CrawlerController - functions moved to respected Repository
* Moved HTMl from BackendModule showLog to Fluid template
* Switched from serialized to json-data for Queue information

### Deprecated

#### Classes

#### Functions & Properties

* ProcessService->countInARun
* ProcessService->crawlerController
* ProcessService->processLimit
* ProcessService->queueRepository
* ProcessService->verbose
* CrawlerController->cleanUpOldQueueEntries()
* CrawlerController->flushQueue()
* CrawlerController->getLogEntriesForSetId()
* Process->getTimeForFirstItem()
* Process->getTimeForLastItem()
* ProcessService->multiProcess()
* ProcessService->reportItemStatus()
* ProcessService->startRequiredProcesses()

### Removed

#### Classes

* EventDispatcher
* EventObserverInterface

#### Functions & Properties

* Process->row
* Queue->row
* CrawlerApi->countEntriesInQueueForPageByScheduleTime()

### Fixed

* Changed result handling for Crawling in case of 500 errors on directRequests
* Set correct tableName for mountPoint queries
* Fallback to alturl is added to ensure crawling of pages including PDF files
* Get fe_user from $GLOBALS['TSFE'] instead of $request->getAttribute()
* Have getTimeForFirstItem() and getTimeForLastItem return 0 is no process found

## Crawler 9.0.0

Crawler 9.0.0 was released on April 14th, 2020

### Added

* Support for TYPO3 9.5.14+
* Support for TYPO3 10LTS
* Execution Strategy classes [@bmack](https://github.com/bmack)
* Middleware implementation for Crawler and FE User
  Authentication [@ichhabrecht](https://github.com/ichhabrecht) [@bmack](https://github.com/bmack)
* GuzzleHttp as http client [@bmack](https://github.com/bmack)
* symfony/console for CommandController for CLI and Scheduler Tasks
* Backend Module uses Fluid for templating [@bmack](https://github.com/bmack)
* Add worker support (e.g. for indexed_search) and change procInstruction registration [@cdro](https://github.com/cdro)
* `_RECURSIVE` option to the subpartParams Configuration of the lookup `_TABLE`
  instructions [@ vzz3](https://github.com/vzz3)
* Rector to CI Pipeline [@TomasVotruba](https://github.com/TomasVotruba)
* PHPStan to CI Pipeline [@TomasVotruba](https://github.com/TomasVotruba)
* Behaviour Driven Tests to CI Pipeline
* Depency for typo3/cms-info
* Code of Conduct
* DDEV Devbox

### Changed

* Implemented Doctrine for Database handling [@cdro](https://github.com/cdro)
* Migrated FE hooks to PSR-15 middleware [@bmack](https://github.com/bmack)
* Switched to Site Handling instead of sys_domain [@bmack](https://github.com/bmack)
* Use TYPO3 Logging API for CrawlerController [@bmack](https://github.com/bmack)
* Switched from ClickMenu to ContextMenu API [@bmack](https://github.com/bmack)
* Migrate access of 'extConf' to TYPO3 9 API [tstahn](https://github.com/tstahn)
* Updated Extension Icons [@bmack](https://github.com/bmack)
* Documentation is updated
* From EXT:lang to EXT:core for V10 compatibility

### Removed

* Support for TYPO3 8
* Support for TYPO3 7
* PHP support for `<7.2` [@TomasVotruba](https://github.com/TomasVotruba)
* Remove root_template_pid option [@bmack](https://github.com/bmack)
* Dependency for `helhum/typo3-console`
* RealURL support
* "legacy" Scheduler Tasks
* nc_staticfile_cache hook not needed for TYPO3 9 LTS+

##### Classes

* AuthenticationService [@bmack](https://github.com/bmack)
* CommandLineController

##### Functions

* BackendModule->loadExtensionSettings()
* CrawlerApi->isPageInQueue()
* CrawlerApi->isPageInQueueTimed()
* CrawlerApi->getUnprocessedItems()
* CrawlerApi->countUnprocessedItems()
* CrawlerApi->removeQueueEntrie()
* CrawlerController->CLI_deleteProcessesMarkedDeleted()

## Sorry !!!

We don't have any changelogs between version 5.1.3 and 9.0.0, version 7 and 8 was never released, we jumped to 9.0.0

## Crawler 5.1.3

Crawler 5.1.3 was released on July 21st, 2017.

### Changes

    [RELEASE] Release of crawler 5.1.3
    [TASK] Added Cache to TypoScriptUtility

## Crawler 5.1.2

Crawler 5.1.2 was released on November 24th, 2016.

### Changes

    [RELEASE] Release of crawler 5.1.2
    [BUGFIX] Scheduler Tasks broken after upgrade to 5.1.1 (composer) (#154)
    [BUGFIX] Fixed incorrect class name in ClassAliasMap (#153)

## Crawler 5.1.1

Crawler 5.1.1 was released on November 21th, 2016.

### Changes

    [RELEASE] Release of crawler 5.1.1
    [BUGFIX] It's not possible to "add process" after upgrade to 5.1.0 (#145)
    [BUGFIX] #1442236317: MenuItem "" is not valid (More information) (#148)
    [BUGFIX] Not possible to add new scheduler tasks (not only Crawler tasks) after upgrade to 5.1.0 (#144)
    [BUGFIX] Scheduler Tasks broken after upgrade to 5.1.0 (#142)

## Crawler 5.1.0

Crawler 5.1.0 was released on November 15th, 2016.

### Changes

    [FEATURE] Remove assignment of queue items to process if process gets killed by cleanup hook
    [FEATURE] Adjust namespace of ProcessCleanupTask (#138)
    [CLEANUP] Streamline ext_emconf.php and ext_localconf.php
    [TASK] Convert locallang_db.xml to xlf Resolves #134
    [TASK] Auto detect TypoScript Template
    [TASK] Moving hooks to Classes/Hooks and create utilities for Hooks and Scheduler tasks
    [TASK] Move "scheduler"-classes into "Classes/Tasks"
    [TASK] Set version to 5.0.10-dev

## Crawler 5.0.9

Crawler 5.0.9 was released on September 16th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.9
    [BUGFIX] Switch to PHP 5.3 compatible array syntax
    [TASK] Set version to 5.0.9-dev

## Crawler 5.0.8

Crawler 5.0.8 was released on September 16th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.8
    [FEATURE] Emit signals before/after a queue item is processed
    [TASK] Update README.md
    [TASK] Add scheduler task for process cleanup hook
    [TASK] Set version to 5.0.8-dev

## Crawler 5.0.7

Crawler 5.0.7 was released on September 6th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.7
    [FEATURE] Adjust autoload configuration for TYPO3 7+ (#117)
    [TASK] Update exception for "no typoscript template found" (#114)
    [TASK] Remove deprecated API call (#112)
    [TASK] Adjust composer psr-4 autoloading - fixes issue #115
    [TASK] Set version to 5.0.7-dev

## Crawler 5.0.6

Crawler 5.0.6 was released on August 22nd, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.6
    Revert "Merge pull request #104 from AOEpeople/feature/remove-curl"
    #107 Fixes deprecated notices (#108)
    [TASK] Set version to 5.0.6-dev

## Crawler 5.0.5

Crawler 5.0.5 was released on August 15th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.5
    [FEATURE] Remove option to request pages by HTTP/HTTPS
    [FEATURE] Remove option to follow redirects
    [FEATURE] Introduce backend utility class to clean up ext_tables.php
    [TASK] Remove obsolete validator class (#101)
    [BUGFIX] Remove dependency for workspaces (#97)
    replace deprecated function call in TCA file, add renderType for select fields (#96)
    [BUGFIX] Crawler context menu throws fatal error
    [TASK] Deleting old tx_crawler_processes entries ends up in slow query
    [BUGFIX] Fix broken displayCond
    Revert "[TASK] Re-enable Workspace after Core Issue #70052 fixed"
    [TASK] Missing "hide"/"disable" field in the configuration record form
    [TASK] config.absRefPrefix not respected by tx_crawler_lib::getFrontendBasePath()
    [TASK] Set version to 5.0.5-dev
    [TASK] Remove "Add Process"-button when no more queue-item can be assigned

## Crawler 5.0.4

Crawler 5.0.4 was released on March 18th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.4
    [TASK] Replace deprecated parameter
    Revert "[TASK] config.absRefPrefix not respected by tx_crawler_lib::getFrontendBasePath()"
    [TASK] Re-enable Workspace after Core Issue #70052 fixed
    Improve configuration record documentation
    [TASK] config.absRefPrefix not respected by tx_crawler_lib::getFrontendBasePath()
    [TASK] Add Travis Config for both TYPO3 6 and 7LTS
    [TASK] Remove deprecated call of GeneralUtility::loadTCA()
    [TASK] Set version to 5.0.4-dev

## Crawler 5.0.3

Crawler 5.0.3 was released on March 10th, 2016.

### Changes

    [RELEASE] Release of crawler 5.0.3
    [TASK] Split Unit and Functional tests
    Update .travis.yml
    Renamed tests -> Tests
    [TASK] Update Travis script to be prepared for TYPO3 7 LTS compatibility update later
    [TASK] Update Documentation
    [TASK] #86620 Add refresh hooks so that the refresh button also removes orphan and old processes.
    [BUGFIX] Links on refresh icon/queue id do not work in TYPO3 7.6
    Set version to 5.0.2-dev
    [FIX] Fixed to ensure traversable else return

## Sorry

We don't have any changes logs later than this.
