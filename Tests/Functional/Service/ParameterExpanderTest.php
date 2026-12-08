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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ParameterExpander::class)]
final class ParameterExpanderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    private ParameterExpander $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages_with_categories.csv');
        $this->subject = $this->get(ParameterExpander::class);
    }

    #[Test]
    public function expandLooksUpRecordsJoinedWithAdditionalTableWithoutUidField(): void
    {
        $values = $this->subject->expand([
            'page' => '[_TABLE:pages; _ADDTABLE:sys_category_record_mm;'
                . ' _WHERE:pages.uid = sys_category_record_mm.uid_foreign'
                . ' AND sys_category_record_mm.tablenames = \'pages\' AND sys_category_record_mm.uid_local = 1]',
        ], 1);

        // The query has no ORDER BY, so the order of the rows depends on the database, fx. PostgreSQL 10
        self::assertEqualsCanonicalizing([2, 4], $values['page']);
    }

    #[Test]
    public function expandLooksUpRecordsJoinedWithAdditionalTableWithUidField(): void
    {
        $values = $this->subject->expand([
            'page' => '[_TABLE:pages; _ADDTABLE:sys_category_record_mm, sys_category;'
                . ' _WHERE:pages.uid = sys_category_record_mm.uid_foreign'
                . ' AND sys_category.uid = sys_category_record_mm.uid_local AND sys_category.title = \'Category 2\']',
        ], 1);

        self::assertEqualsCanonicalizing([3, 4], $values['page']);
    }

    #[Test]
    public function expandLooksUpRecordsJoinedWithAdditionalTableWithUidFieldAndQualifiedPidField(): void
    {
        $values = $this->subject->expand([
            'page' => '[_TABLE:pages; _PIDFIELD:pages.pid; _ADDTABLE:sys_category_record_mm, sys_category;'
                . ' _WHERE:pages.uid = sys_category_record_mm.uid_foreign'
                . ' AND sys_category.uid = sys_category_record_mm.uid_local AND sys_category.title = \'Category 2\']',
        ], 1);

        self::assertEqualsCanonicalizing([3, 4], $values['page']);
    }

    #[Test]
    public function expandLooksUpDefaultLanguageRecordsJoinedWithAdditionalTableWithLanguageFields(): void
    {
        $values = $this->subject->expand([
            'page' => '[_TABLE:pages; _ENABLELANG:1; _ADDTABLE:sys_category_record_mm, sys_category;'
                . ' _WHERE:pages.uid = sys_category_record_mm.uid_foreign'
                . ' AND sys_category.uid = sys_category_record_mm.uid_local AND sys_category.title = \'Category 2\']',
        ], 1);

        self::assertEqualsCanonicalizing([3, 4], $values['page']);
    }
}
