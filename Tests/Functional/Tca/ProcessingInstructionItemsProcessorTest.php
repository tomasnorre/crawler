<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Tca;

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

use AOE\Crawler\Tca\ProcessingInstructionItemsProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\ItemProcessingService;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorContext;
use TYPO3\CMS\Core\Schema\Struct\SelectItem;
use TYPO3\CMS\Core\Schema\Struct\SelectItemCollection;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Processes the items of tx_crawler_configuration.processing_instruction_filter the way the TYPO3 backend does,
 * with the itemsProcessors of the TCA.
 */
#[CoversClass(ProcessingInstructionItemsProcessor::class)]
final class ProcessingInstructionItemsProcessorTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    #[Test]
    public function theProcessingInstructionFilterListsTheRegisteredProcessingInstructions(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['procInstructions'] = [
            'crawler' => [
                'key' => 'tx_crawler_test',
                'value' => 'Test instruction',
            ],
        ];

        $items = $this->get(ItemProcessingService::class)->processItems(
            new SelectItemCollection(),
            new ItemsProcessorContext(
                table: 'tx_crawler_configuration',
                field: 'processing_instruction_filter',
                row: [],
                fieldConfiguration: $GLOBALS['TCA']['tx_crawler_configuration']['columns']['processing_instruction_filter']['config'],
                processorParameters: [],
                realPid: 0,
                site: new NullSite(),
            )
        );

        $item = iterator_to_array($items, false)[0] ?? null;
        self::assertCount(1, $items);
        self::assertInstanceOf(SelectItem::class, $item);
        self::assertSame('Test instruction [tx_crawler_test]', $item->getLabel());
        self::assertSame('tx_crawler_test', $item->getValue());
        self::assertStringEndsWith('ext/crawler/Resources/Public/Icons/Extension.svg', (string) $item->getIcon());
    }
}
