<?php

declare(strict_types=1);

namespace AOE\Crawler\Tca;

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

use TYPO3\CMS\Core\DataHandling\ItemsProcessorContext;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Schema\Struct\SelectItem;
use TYPO3\CMS\Core\Schema\Struct\SelectItemCollection;

/**
 * Adds the processing instructions that extensions register in
 * $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['procInstructions'] as items of the field
 * tx_crawler_configuration.processing_instruction_filter, each with the icon of its extension.
 *
 * @internal
 * @psalm-api itemsProcessors in Configuration/TCA/tx_crawler_configuration.php
 */
final readonly class ProcessingInstructionItemsProcessor implements ItemsProcessorInterface
{
    public function __construct(
        private PackageManager $packageManager,
    ) {
    }

    #[\Override]
    public function processItems(SelectItemCollection $items, ItemsProcessorContext $context): SelectItemCollection
    {
        $processingInstructions = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['procInstructions'] ?? null;
        if (!is_array($processingInstructions)) {
            return $items;
        }

        foreach ($processingInstructions as $extensionKey => $processingInstruction) {
            $items->add(new SelectItem(
                type: 'select',
                label: $processingInstruction['value'] . ' [' . $processingInstruction['key'] . ']',
                value: $processingInstruction['key'],
                icon: $this->getExtensionIcon((string) $extensionKey),
            ));
        }

        return $items;
    }

    private function getExtensionIcon(string $extensionKey): ?string
    {
        $package = $this->packageManager->getPackage($extensionKey);
        if (!$package->getPackageIcon()) {
            return null;
        }
        return $package->getPackagePath() . $package->getPackageIcon();
    }
}
