<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Resources;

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

use AOE\Crawler\Controller\Backend\Value\ConfigurationOption;
use AOE\Crawler\Tests\Functional\LanguageServiceTestTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The select boxes of the Start Crawling backend module, see Resources/Private/Partials/Backend/CrawlingSelectBoxes.html
 */
final class CrawlingSelectBoxesTest extends FunctionalTestCase
{
    use LanguageServiceTestTrait;

    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupLanguageService();
    }

    #[Test]
    public function rendersTheConfigurationsAsMultipleSelectBox(): void
    {
        $page = $this->renderSelectBoxes([
            'configurationOptions' => [
                new ConfigurationOption('default', false),
                new ConfigurationOption('<news>', true),
            ],
        ]);

        $select = $this->getSelectBox($page, 'configurationSelection[]');
        self::assertTrue($select->hasAttribute('multiple'));
        self::assertSame([
            'default' => 'default',
            '<news>' => '<news>',
        ], $this->getOptionLabelsByValue($page, $select));
        self::assertSame(['<news>'], $this->getSelectedValues($page, $select));
    }

    #[Test]
    public function rendersTheCrawlingDepthSelectBox(): void
    {
        $page = $this->renderSelectBoxes([
            'crawlingDepth' => 2,
        ]);

        $select = $this->getSelectBox($page, 'crawlingDepth');
        self::assertFalse($select->hasAttribute('multiple'));
        self::assertSame(
            [
                '0' => 'This page',
                '1' => '1 level',
                '2' => '2 levels',
                '3' => '3 levels',
                '4' => '4 levels',
                '99' => 'Infinite',
            ],
            $this->getOptionLabelsByValue($page, $select)
        );
        self::assertSame(['2'], $this->getSelectedValues($page, $select));
    }

    #[Test]
    public function selectsTheCurrentPageAsCrawlingDepthByDefault(): void
    {
        $page = $this->renderSelectBoxes([
            'crawlingDepth' => 0,
        ]);

        self::assertSame(['0'], $this->getSelectedValues($page, $this->getSelectBox($page, 'crawlingDepth')));
    }

    #[Test]
    public function rendersTheScheduledTimeSelectBox(): void
    {
        $page = $this->renderSelectBoxes([
            'scheduledTime' => '04:00',
        ]);

        $select = $this->getSelectBox($page, 'tstamp');
        self::assertFalse($select->hasAttribute('multiple'));
        self::assertSame(
            [
                'now' => 'Now',
                'midnight' => 'Midnight',
                '04:00' => '4 AM',
            ],
            $this->getOptionLabelsByValue($page, $select)
        );
        self::assertSame(['04:00'], $this->getSelectedValues($page, $select));
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderSelectBoxes(array $variables): \DOMXPath
    {
        $view = $this->get(ViewFactoryInterface::class)->create(new ViewFactoryData(
            templatePathAndFilename: 'EXT:crawler/Resources/Private/Partials/Backend/CrawlingSelectBoxes.html',
        ));
        $view->assignMultiple([
            'configurationOptions' => [],
            'crawlingDepth' => 0,
            'scheduledTime' => 'now',
            ...$variables,
        ]);

        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $view->render(), LIBXML_NOERROR);

        return new \DOMXPath($document);
    }

    private function getSelectBox(\DOMXPath $page, string $name): \DOMElement
    {
        $select = $page->query('//select[@name="' . $name . '"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $select);

        return $select;
    }

    /**
     * @return array<string, string>
     */
    private function getOptionLabelsByValue(\DOMXPath $page, \DOMElement $select): array
    {
        $labelsByValue = [];
        foreach ($page->query('option', $select) as $option) {
            self::assertInstanceOf(\DOMElement::class, $option);
            $labelsByValue[$option->getAttribute('value')] = trim($option->textContent);
        }

        return $labelsByValue;
    }

    /**
     * @return list<string>
     */
    private function getSelectedValues(\DOMXPath $page, \DOMElement $select): array
    {
        $selectedValues = [];
        foreach ($page->query('option[@selected]', $select) as $option) {
            self::assertInstanceOf(\DOMElement::class, $option);
            $selectedValues[] = $option->getAttribute('value');
        }

        return $selectedValues;
    }
}
