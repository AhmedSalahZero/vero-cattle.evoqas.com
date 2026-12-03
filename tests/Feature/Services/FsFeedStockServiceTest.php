<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFeedStockServiceTest — the figures shown on Feed Stock and Feeding & Health
//   1 common unit of measure   2 tiles   3 notes (no price, minimum purchase, mixed units, no item)
//   4 opening cost per unit    5 phase gain follows the scenario   6 no active type
//
//  📌 METHODOLOGY REFERENCE: FeedStockCoveragePurchasing (#63), UnitEconomicsPerHead (#72)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFeedStockService;
use App\Services\FsPlanModel;
use Tests\TestCase;

class FsFeedStockServiceTest extends TestCase
{
    private function plan(array $items, array $type = [], array $over = []): array
    {
        $t = array_replace_recursive([
            'name' => 'A', 'active' => true, 'w0' => 100, 'buyPpk' => 10, 'sellPpk' => 20, 'vacc' => 0, 'med' => 0, 'mort' => 0, 'bh' => 0, '_pm' => 1,
            'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => ['f1' => 10, 'f2' => 1]]], 'pbase' => [],
            'buys' => ['head' => ['2027-01' => 10], 'w' => [], 'ppk' => ['2027-01' => 10]], 'sells' => ['ppk' => ['2027-01' => 20]],
        ], $type);

        return FsPlanModel::fill($over + [
            'start' => '2027-01', 'n' => 6, 'scen' => 'base', 'capacity' => 0, 'custDays' => 0, 'suppDays' => 0,
            'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0],
            'feed' => ['nid' => 3, 'items' => $items],
            'scenarios' => ['low' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => -10, 'mort' => 0], 'base' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => 0, 'mort' => 0], 'high' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => 10, 'mort' => 0]],
            'types' => [$t], 'open' => [],
        ]);
    }

    private function item(string $id, string $uom = 'kg', float $price = 2, array $more = []): array
    {
        return $more + ['id' => $id, 'name' => "Item $id", 'uom' => $uom, 'rUom' => 'kg', 'conv' => 1, 'openQty' => 0, 'openValue' => 0, 'cover' => 0, 'moq' => 0, 'prices' => ['2027-01' => $price]];
    }

    public function test_the_common_unit_is_known_only_when_every_item_uses_the_same(): void
    {
        $this->assertSame('kg', FsFeedStockService::commonUom([$this->item('f1'), $this->item('f2')]));
        $this->assertSame('', FsFeedStockService::commonUom([$this->item('f1'), $this->item('f2', 'ton')]));
        $this->assertSame('', FsFeedStockService::commonUom([]));
        $this->assertSame('kg', FsFeedStockService::commonUom([$this->item('f1', ' kg ')]));
    }

    public function test_the_tiles_add_up(): void
    {
        $P = $this->plan([$this->item('f1'), $this->item('f2', 'kg', 5)]);
        $r = (new FsFeedStockService())->calc($P, ['stock'])['stock'];
        // 10 head x 30 days x 2 months: 6,000 kg of f1 at 2 and 600 kg of f2 at 5
        $this->assertEquals(12000.0 + 3000.0, $r['tiles']['eaten']);
        $this->assertEquals(15000.0, $r['tiles']['purchased']);
        $this->assertEquals(0.0, $r['tiles']['paidMinusEaten']);
        $this->assertEquals(6600.0, $r['tiles']['purchasedQty']);
        $this->assertEquals('kg', $r['commonUom']);
        $this->assertEquals(15000.0 / (10 * 60), $r['tiles']['costPerHeadDay']);
        $this->assertEquals(0.0, $r['tiles']['endStock']);
        $this->assertCount(6, $r['rows']);
        $this->assertEquals(6000.0 + 1500.0, $r['rows'][0]['con']);
    }

    public function test_mixed_units_show_no_total_quantity_and_a_note(): void
    {
        $P = $this->plan([$this->item('f1', 'ton', 2000, ['conv' => 1000]), $this->item('f2', 'kg', 5)]);
        $r = (new FsFeedStockService())->calc($P, ['stock'])['stock'];
        $this->assertNull($r['tiles']['purchasedQty']);
        $this->assertNull($r['rows'][0]['qty']);
        $this->assertTrue($r['notes']['mixedUnits']);
    }

    public function test_an_item_eaten_but_without_a_price_is_named(): void
    {
        $P = $this->plan([$this->item('f1', 'kg', 0), $this->item('f2')]);
        $r = (new FsFeedStockService())->calc($P, ['stock'])['stock'];
        $this->assertSame(['Item f1'], $r['notes']['noPrice']);
        $this->assertFalse($r['notes']['noItems']);
    }

    public function test_the_months_of_minimum_purchase_are_counted(): void
    {
        $P = $this->plan([$this->item('f1', 'kg', 2, ['moq' => 5000]), $this->item('f2')]);
        $r = (new FsFeedStockService())->calc($P, ['stock'])['stock'];
        $this->assertSame(2, $r['notes']['minMonths']);                                  // January and February
    }

    public function test_no_item_is_noted_and_costs_nothing(): void
    {
        $P = $this->plan([], [], ['feed' => ['nid' => 3, 'items' => [], 'cleared' => true]]);
        $r = (new FsFeedStockService())->calc($P, ['stock', 'feed']);
        $this->assertTrue($r['stock']['notes']['noItems']);
        $this->assertTrue($r['feed']['noItems']);
        $this->assertFalse($r['stock']['notes']['mixedUnits']);                          // no item is not "mixed units"
        $this->assertEquals(0.0, $r['stock']['tiles']['eaten']);
    }

    public function test_the_opening_cost_per_unit_is_value_over_quantity(): void
    {
        $P = $this->plan([$this->item('f1', 'kg', 2, ['openQty' => 1000, 'openValue' => 2500]), $this->item('f2')]);
        $r = (new FsFeedStockService())->calc($P, ['stock'])['stock'];
        $this->assertEquals(2.5, $r['items'][0]['openCostPerUnit']);
        $this->assertNull($r['items'][1]['openCostPerUnit']);                              // no opening quantity: nothing to divide
        $this->assertEquals(2500.0, $r['tiles']['openStock']);
    }

    public function test_the_phase_gain_follows_the_selected_scenario(): void
    {
        $base = (new FsFeedStockService())->calc($this->plan([$this->item('f1'), $this->item('f2')]), ['feed'])['feed']['types'][0];
        $low  = (new FsFeedStockService())->calc($this->plan([$this->item('f1'), $this->item('f2')], [], ['scen' => 'low']), ['feed'])['feed']['types'][0];
        $this->assertEquals(60.0, $base['phases'][0]['gain']);                              // 2 months x 1 kg x 30 days
        $this->assertEqualsWithDelta(54.0, $low['phases'][0]['gain'], 1e-9);                // 10% less gain
        $this->assertEquals(60.0, $base['gain']);
        $this->assertEquals(22.0, $base['phases'][0]['feedPerDay']);                      // 10 kg x 2 + 1 kg x 2 EGP
    }

    public function test_a_type_with_no_phase_has_no_unit_economics_and_no_active_type_is_flagged(): void
    {
        $P = $this->plan([$this->item('f1'), $this->item('f2')]);
        $P['types'][0]['phases'] = [];
        $r = (new FsFeedStockService())->calc($P, ['feed'])['feed'];
        $this->assertNull($r['types'][0]['ue']);
        $this->assertEquals([], $r['types'][0]['phases']);
        $P['types'][0]['active'] = false;
        $this->assertTrue((new FsFeedStockService())->calc($P, ['feed'])['feed']['noActive']);
    }
}
