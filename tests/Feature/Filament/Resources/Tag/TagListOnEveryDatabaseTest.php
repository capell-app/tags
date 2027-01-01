<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class)
    ->group('tag');

// Names and addresses are stored as JSON, one for each language, which the databases order and compare differently.
// scripts/verify-postgresql.sh runs this file on PostgreSQL.

beforeEach(function (): void {
    Language::factory()->default()->create();
    Language::factory()->create(['code' => 'de', 'locale' => 'de_DE']);
    test()->actingAsAdmin();
    app()->setLocale('en');
});

it('sorts and searches tags by the name the person reads', function (): void {
    // In the order of the first language, Birne stands before Apfel.
    $pear = Tag::factory()->type(TagTypeEnum::Page)->create([
        'name' => ['en' => 'apricot', 'de' => 'Birne'], 'slug' => ['en' => 'apricot', 'de' => 'birne'],
    ]);
    $apple = Tag::factory()->type(TagTypeEnum::Page)->create([
        'name' => ['en' => 'Banana', 'de' => 'Apfel'], 'slug' => ['en' => 'banana', 'de' => 'apfel'],
    ]);
    // Read by its English name, as it has no German one.
    $cherry = Tag::factory()->type(TagTypeEnum::Page)->create([
        'name' => ['en' => 'Cherry'], 'slug' => ['en' => 'cherry'],
    ]);

    livewire(ListTags::class)
        ->assertCanSeeTableRecords([$pear, $apple, $cherry], inOrder: true)
        ->sortTable('name', 'desc')
        ->assertCanSeeTableRecords([$cherry, $apple, $pear], inOrder: true)
        ->set('activeLocale', 'de')
        ->sortTable('name')
        ->assertCanSeeTableRecords([$apple, $pear, $cherry], inOrder: true)
        ->sortTable('slug')
        ->assertCanSeeTableRecords([$apple, $pear, $cherry], inOrder: true)
        ->searchTable('Birn')
        ->assertCanSeeTableRecords([$pear])
        ->assertCanNotSeeTableRecords([$apple, $cherry]);
});

it('finds a tag typed without its capital on SQLite and PostgreSQL', function (): void {
    $tag = Tag::factory()->type(TagTypeEnum::Page)->create(['name' => ['en' => 'Garden'], 'slug' => ['en' => 'outdoors']]);

    livewire(ListTags::class)
        ->searchTable('garden')
        ->assertCanSeeTableRecords([$tag]);
})->skip(
    fn (): bool => in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true),
    'MySQL and MariaDB compare the text inside JSON by its capitals.',
);

it('saves a copy of a tag under a name no other tag has', function (): void {
    $tag = Tag::factory()->type(TagTypeEnum::Page)->create(['name' => ['en' => 'Garden'], 'slug' => ['en' => 'garden']]);
    Tag::factory()->type(TagTypeEnum::Page)->create(['name' => ['en' => 'Garden (2)'], 'slug' => ['en' => 'garden-2']]);

    livewire(ListTags::class)
        ->callAction(TestAction::make('replicate')->table($tag))
        ->assertHasNoFormErrors();

    $names = Tag::query()->get()->map(fn (Tag $tag): mixed => $tag->getTranslation('name', 'en'));

    expect($names)->toHaveCount(3)->and($names->unique())->toHaveCount(3);
});
