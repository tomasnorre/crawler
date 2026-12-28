<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\Expression\InlineIfToExplicitIfRector;
use Rector\Config\RectorConfig;
use Rector\Core\Configuration\Option;
use Rector\DeadCode\Rector\Property\RemoveSetterOnlyPropertyAndMethodCallRector;
use Rector\Php74\Rector\If_\IfToNullCoalescingAssignRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Set\ValueObject\SetList;
use Ssch\TYPO3Rector\Notifications\Christmas2026;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;
use Ssch\TYPO3Rector\TYPO313\v0\MigrateTypoScriptFrontendControllerReadOnlyPropertiesRector;
use Ssch\Typo3RectorTestingFramework\Set\NimutTestingFrameworkSetList;

const BASE_DIR = __DIR__ . '/../..';

return RectorConfig::configure()
    ->withPaths([
        BASE_DIR . '/Classes',
        BASE_DIR . '/Configuration',
        BASE_DIR . '/Tests'
    ])
    ->withSkip([
        BASE_DIR . '/Tests/Functional/Fixtures/Extensions/typo3_console/ext_emconf.php',
        BASE_DIR . '/Tests/Acceptance/Fixtures/crawler_acceptance/ext_emconf.php',
        BASE_DIR . '/Tests/UnitTestsBootstrap.php',
        BASE_DIR . '/Tests/FunctionalTestsBootstrap.php',
        ReadOnlyClassRector::class => null,
        InlineArrayReturnAssignRector::class => [
            BASE_DIR . '/Classes/Service/ConfigurationService.php',
        ],
        InlineIfToExplicitIfRector::class => null,
        Christmas2026::class
    ])
    ->withAutoloadPaths([
        BASE_DIR . '/Classes'
    ])
    ->withImportNames(false)
    ->withSets([
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        SetList::TYPE_DECLARATION,
        PHPUnitSetList::COMPOSER_BASED,
        Typo3LevelSetList::UP_TO_TYPO3_14
    ])->withPhpSets(php82: true);
