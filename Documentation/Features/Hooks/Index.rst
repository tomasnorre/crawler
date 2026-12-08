..  include:: /Includes.rst.txt

..  _hooks:

=====
Hooks
=====

Register the following hooks in :file:`ext_localconf.php` of your extension.

..  _hooks-excludeDoktype:

excludeDoktype Hook
===================

..  deprecated:: 14.0.0
    Will be removed in 15.0. Use the PSR-14 event
    :ref:`psr14-modify-skip-page-event` instead.

By adding doktype ids to following array you can exclude them from
being crawled:

..  code-block:: php
    :caption: packages/my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype'][] = <dokTypeId>

The same with a listener of the :ref:`psr14-modify-skip-page-event`:

..  literalinclude:: ../Events/_ModifySkipPageEventListener_excludeDoktype.php
    :caption: packages/my_extension/Classes/EventListener/SkipDoktypeListener.php

..  _hooks-getPageTSconfigForId:

getPageTSconfigForId Hook
=========================

..  deprecated:: 14.0.0
    Will be removed in 15.0. Use the PSR-14 event
    :ref:`psr14-modify-page-tsconfig-event` instead.

Changes the page TSconfig that the crawler reads its configurations from.

..  code-block:: php
    :caption: packages/my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'][] =
        \MyVendor\MyExtension\Hooks\PageTSconfigHook::class . '->modify';

..  _hooks-expandParameters:

expandParameters Hook
=====================

..  deprecated:: 14.0.0
    Will be removed in 15.0. Use the PSR-14 event
    :ref:`psr14-modify-parameter-values-event` instead.

Expands your own placeholders in the parameters of a crawler configuration.

..  code-block:: php
    :caption: packages/my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['crawler/class.tx_crawler_lib.php']['expandParameters'][] =
        \MyVendor\MyExtension\Hooks\ExpandParametersHook::class . '->expand';

..  _hooks-processUrls:

processUrls Hook
================

..  deprecated:: 14.0.0
    Will be removed in 15.0. Use the PSR-14 event
    :ref:`psr14-modify-crawler-configurations-event` instead.

Changes the crawler configurations of a page. The hook gets them as arrays in
`$params['res']`.

..  code-block:: php
    :caption: packages/my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'][] =
        \MyVendor\MyExtension\Hooks\ProcessUrlsHook::class . '->process';

pageVeto Hook
=============

..  deprecated:: 11.0.0
    Removed in 13.0, please migrate to the PSR-14 Event :ref:`psr14-modify-skip-page-event`!
