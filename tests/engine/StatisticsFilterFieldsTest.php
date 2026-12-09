<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../code/admin/tablecolumns.php';
require_once __DIR__ . '/../../code/managementapi.php';

/**
 * Editors offer filter fields from AvailableColumns while the queries accept fields from
 * their own whitelists. A field known to only one side either breaks the report or stays
 * unreachable, so the lists are checked against each other here.
 */
final class StatisticsFilterFieldsTest extends TestCase
{
    private static function statisticsWhitelist(): array
    {
        return (new ReflectionClassConstant(Db::class, 'FILTERABLE_FIELDS'))->getValue();
    }

    public static function tableTypes(): array
    {
        $statistics = self::statisticsWhitelist();
        return [
            'campaign statistics table' => ['stats', $statistics],
            'global statistics view' => ['globalstats', $statistics],
            'dashboard' => ['campaigns', $statistics],
            'allowed clicks' => ['allowed', Db::CLICK_FILTER_FIELDS['clicks']],
            'leads' => ['leads', Db::CLICK_FILTER_FIELDS['clicks']],
            'blocked clicks' => ['blocked', Db::CLICK_FILTER_FIELDS['blocked']],
        ];
    }

    #[DataProvider('tableTypes')]
    public function testEveryOfferedFilterFieldIsAcceptedByTheQueryLayer(string $type, array $accepted): void
    {
        $offered = AvailableColumns::get_filter_fields_for_type($type);

        $this->assertNotSame([], $offered);
        $this->assertSame($offered, array_values(array_unique($offered)), "$type: duplicate fields");
        // param is the editor alias of param.<name>, which every query accepts as well
        $this->assertSame([], array_values(array_diff($offered, [...$accepted, 'param'])), "$type: fields rejected by the query layer");
    }

    public function testManagementApiAcceptsEveryFieldOfCampaignStatisticsTables(): void
    {
        $offered = array_values(array_diff(AvailableColumns::get_filter_fields_for_type('stats'), ['param']));

        $api = (new ReflectionClassConstant(ManagementApi::class, 'FILTER_FIELDS'))->getValue();
        $this->assertSame($offered, $api);
    }

    public function testEveryGroupingDimensionIsFilterable(): void
    {
        // date is the time range of the header, not a filter rule
        $expected = array_values(array_diff(AvailableColumns::get_columns_for_type('groupby'), ['date']));

        $this->assertSame([], array_values(array_diff($expected, AvailableColumns::get_filter_fields_for_type('stats'))));
    }

    public function testRefererIsOfferedWhereItIsStored(): void
    {
        $this->assertContains('referer', AvailableColumns::get_columns_for_type('allowed'));
        $this->assertContains('referer', AvailableColumns::get_columns_for_type('leads'));
        $this->assertNotContains('referer', AvailableColumns::get_columns_for_type('blocked'));
        $this->assertArrayHasKey('referer', TableColumns::$clickClmns);

        $this->assertContains('referer', AvailableColumns::get_filter_fields_for_type('allowed'));
        $this->assertContains('referer', AvailableColumns::get_filter_fields_for_type('leads'));
        $this->assertNotContains('referer', AvailableColumns::get_filter_fields_for_type('blocked'));
    }
}
