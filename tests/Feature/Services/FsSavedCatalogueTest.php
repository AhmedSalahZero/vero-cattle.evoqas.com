<?php

namespace Tests\Feature\Services;

// A cattle type or feed item typed in one study is offered in the lists of every other study of the company.
// 📌 METHODOLOGY REFERENCE: SavedCattleTypeAndFeedCatalogue (#92)

use App\Services\FsPlanSeedService;
use App\Services\FsStudyService;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class FsSavedCatalogueTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
    }

    private function study(int $co, string $name, array $types, array $items): void
    {
        $svc = new FsStudyService();
        $s   = $svc->create($co, null, ['name' => $name, 'start_ym' => '2026-01', 'months' => 12, 'scenario' => 'base']);
        $svc->docSave($s, 'plan', ['types' => array_map(fn ($t) => ['name' => $t], $types), 'feed' => ['items' => $items]], 0);
    }

    public function test_types_typed_in_a_study_are_offered_in_other_studies_of_the_company_only(): void
    {
        $this->study(1, 'A', ['Holstein bull calves', 'Mixed Balady'], []);
        $this->study(1, 'B', ['Mixed Balady', 'Buffalo'], []);
        $svc = new FsPlanSeedService();
        $this->assertEqualsCanonicalizing(['Holstein bull calves', 'Mixed Balady', 'Buffalo'], $svc->knownTypes(1));
        $this->assertSame([], $svc->knownTypes(2));
    }

    public function test_feed_items_are_listed_once_by_name_with_their_units_and_the_placeholder_is_skipped(): void
    {
        $this->study(1, 'A', [], [['name' => 'Corn', 'uom' => 'ton', 'rUom' => 'kg', 'conv' => 1000, 'cover' => 20, 'moq' => 5], ['name' => 'New feed item']]);
        $this->study(1, 'B', [], [['name' => 'corn', 'uom' => 'bag']]);
        $items = (new FsPlanSeedService())->knownFeedItems(1);
        $this->assertCount(1, $items);
        $this->assertSame('corn', mb_strtolower($items[0]['name']));
        $this->assertSame([], (new FsPlanSeedService())->knownFeedItems(2));
    }
}
