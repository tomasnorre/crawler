<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Domain\Repository;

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

use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Covers the query with given parent ids, reading the rootline is covered by the functional test
 */
#[CoversClass(ConfigurationRepository::class)]
class ConfigurationRepositoryTest extends UnitTestCase
{
    #[Test]
    public function getCrawlerConfigurationRecordsFromRootLineReturnsVisibleRecordsOfGivenParentIds(): void
    {
        $records = [
            [
                'uid' => 1,
                'name' => 'default',
            ],
        ];

        $deletedRestriction = $this->createStub(DeletedRestriction::class);
        $hiddenRestriction = $this->createStub(HiddenRestriction::class);
        GeneralUtility::addInstance(DeletedRestriction::class, $deletedRestriction);
        GeneralUtility::addInstance(HiddenRestriction::class, $hiddenRestriction);

        $addedRestrictions = [];
        $restrictions = $this->createMock(QueryRestrictionContainerInterface::class);
        $restrictions->expects(self::once())->method('removeAll')->willReturnSelf();
        $restrictions->expects(self::exactly(2))->method('add')->willReturnCallback(
            function (object $restriction) use (
                &$addedRestrictions,
                $restrictions
            ): QueryRestrictionContainerInterface {
                $addedRestrictions[] = $restriction;
                return $restrictions;
            }
        );

        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->expects(self::once())->method('in')->with('pid', ':pids')->willReturn('pid IN (:pids)');

        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn($records);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')->willReturn($restrictions);
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->expects(self::once())->method('createNamedParameter')
            ->with([3, 5], ArrayParameterType::INTEGER)
            ->willReturn(':pids');
        $queryBuilder->expects(self::once())->method('select')->with('*')->willReturnSelf();
        $queryBuilder->expects(self::once())->method('from')->with(ConfigurationRepository::TABLE_NAME)
            ->willReturnSelf();
        $queryBuilder->expects(self::once())->method('where')->with('pid IN (:pids)')->willReturnSelf();
        $queryBuilder->expects(self::once())->method('orderBy')->with('name')->willReturnSelf();
        $queryBuilder->method('executeQuery')->willReturn($result);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->expects(self::once())->method('getQueryBuilderForTable')
            ->with(ConfigurationRepository::TABLE_NAME)
            ->willReturn($queryBuilder);

        $subject = new ConfigurationRepository($connectionPool);

        self::assertSame($records, $subject->getCrawlerConfigurationRecordsFromRootLine(7, [3, 5]));
        self::assertSame([$deletedRestriction, $hiddenRestriction], $addedRestrictions);
    }
}
