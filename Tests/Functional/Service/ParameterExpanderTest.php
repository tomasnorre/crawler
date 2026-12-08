<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Service;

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

use AOE\Crawler\Service\ParameterExpander;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The additional tables of _ADDTABLE are joined into the query, so the fields of the main table must stay unambiguous
 * when the additional table has fields with the same name, fx. uid and pid.
 */
final class ParameterExpanderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_record_mm.csv');
    }

    #[Test]
    public function expandReturnsUidsWhenAdditionalTableHasUidField(): void
    {
        $values = $this->expand('[_TABLE:sys_category; _PID:1; _ADDTABLE:pages; _WHERE:pages.uid = sys_category.pid]');

        self::assertSame([1, 2, 3], $values);
    }

    #[Test]
    public function expandReturnsFieldValuesWhenAdditionalTableHasFieldWithSameName(): void
    {
        $values = $this->expand(
            '[_TABLE:sys_category; _FIELD:title; _PID:1; _ADDTABLE:pages; _WHERE:pages.uid = sys_category.pid]'
        );

        self::assertSame(['Category 1', 'Category 2', 'Category 2 - translated'], $values);
    }

    #[Test]
    public function expandSkipsTranslationsWhenAdditionalTableHasTranslationParentField(): void
    {
        $values = $this->expand(
            '[_TABLE:sys_category; _PID:1; _ADDTABLE:pages; _WHERE:pages.uid = sys_category.pid; _ENABLELANG:1]'
        );

        self::assertSame([1, 2], $values);
    }

    #[Test]
    public function expandReturnsUidsWhenAdditionalTableHasNoUidField(): void
    {
        $values = $this->expand(
            '[_TABLE:sys_category; _PID:1; _ADDTABLE:sys_category_record_mm;'
            . ' _WHERE:sys_category_record_mm.uid_local = sys_category.uid]'
        );

        self::assertSame([2], $values);
    }

    #[Test]
    public function expandReturnsNoValuesWhenAdditionalTableHasNoMatchingRecord(): void
    {
        $values = $this->expand(
            '[_TABLE:sys_category; _PID:2; _ADDTABLE:sys_category_record_mm;'
            . ' _WHERE:sys_category_record_mm.uid_local = sys_category.uid]'
        );

        self::assertSame([], $values);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function expand(string $parameterValue): array
    {
        $expandedParameters = $this->get(ParameterExpander::class)->expand([
            'category' => $parameterValue,
        ], 1);

        // The query has no ORDER BY, so PostgreSQL may return the records in any order
        $values = $expandedParameters['category'];
        sort($values);

        return $values;
    }
}
