<?php

declare(strict_types=1);

use Capell\Admin\Filament\ListKit\Widgets\ListKitChartWidget;
use Capell\Admin\Filament\ListKit\Widgets\ListKitStatsWidget;
use Capell\Core\Models\Language;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tags\Models\Taggable;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

uses(CreatesAdminUser::class);

/**
 * The tags list kit tiles as a person sees them: label => [count, link query].
 *
 * @return array<string, array{count: string, query: array<int|string, mixed>}>
 */
function tagsListKitTiles(): array
{
    $html = Livewire::test(ListKitStatsWidget::class, ['resource' => ListTags::getResource()])->html();
    preg_match_all(
        '/<(?:a|div)\b([^>]*)>\s*<div class="fi-wi-stats-overview-stat-content">.*?fi-wi-stats-overview-stat-label">\s*(.*?)\s*<.*?fi-wi-stats-overview-stat-value">\s*(.*?)\s*</s',
        $html,
        $matches,
        PREG_SET_ORDER,
    );
    $tiles = [];

    foreach ($matches as $match) {
        preg_match('/href="([^"]*)"/', $match[1], $href);
        parse_str((string) parse_url(html_entity_decode($href[1] ?? ''), PHP_URL_QUERY), $query);
        $tiles[html_entity_decode($match[2])] = ['count' => html_entity_decode($match[3]), 'query' => $query];
    }

    return $tiles;
}

function usedTag(): Tag
{
    $tag = Tag::factory()->create();
    Taggable::query()->create(['tag_id' => $tag->id, 'taggable_type' => 'unavailable', 'taggable_id' => 7, 'workspace_id' => 0]);

    return $tag;
}

beforeEach(function (): void {
    Language::factory()->default()->create();
    Cache::flush();
    Livewire::withoutLazyLoading();
    test()->actingAsAdmin();
});

it('shows the tiles and collapsed filters above the tags list and keeps the merge action and featured toggle', function (): void {
    Livewire::test(ListTags::class)
        ->assertSuccessful()
        ->assertSeeLivewire(ListKitStatsWidget::class) // @phpstan-ignore method.notFound
        ->assertDontSeeLivewire(ListKitChartWidget::class)
        ->assertSeeHtml('x-show="areFiltersOpen"')
        ->assertActionExists(TestAction::make('mergeTags')->table()->bulk())
        ->assertTableColumnExists('featured');
});

it('counts tags attached to nothing on the Unused tile, not tags something still uses', function (): void {
    usedTag();
    Tag::factory()->count(2)->create();

    expect(array_map(static fn (array $tile): string => $tile['count'], tagsListKitTiles()))->toBe([
        __('capell-tags::table.all_tags') => '3',
        __('capell-tags::table.unused_tags') => '2',
    ]);
});

it('opens the tags list showing only unused tags when the Unused tile is followed', function (): void {
    $used = usedTag();
    $unused = Tag::factory()->create();
    $query = tagsListKitTiles()[__('capell-tags::table.unused_tags')]['query'];

    expect($query)->toBe(['filters' => ['unused' => ['isActive' => '1']]]);

    Livewire::withQueryParams($query)
        ->test(ListTags::class)
        ->assertCanSeeTableRecords([$unused])
        ->assertCanNotSeeTableRecords([$used]);
});

it('filters the tags list to one tag type', function (): void {
    $pageTag = Tag::factory()->type(TagTypeEnum::Page)->create();
    $contentTag = Tag::factory()->type(TagTypeEnum::Content)->create();

    Livewire::test(ListTags::class)
        ->filterTable('type', TagTypeEnum::Page->value)
        ->assertCanSeeTableRecords([$pageTag])
        ->assertCanNotSeeTableRecords([$contentTag]);
});
