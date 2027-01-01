<?php

declare(strict_types=1);

use Capell\Admin\Filament\Resources\Pages\Pages\ListPages;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class)
    ->group('tag');

// A tag is shown by the name it has when it has none in the language somebody reads the admin in.

beforeEach(function (): void {
    Language::factory()->default()->create();
    test()->actingAsAdmin();
    app()->setLocale('de');
});

it('names the tags to choose from in a merge when they have no name in the admin language', function (): void {
    $tags = Tag::factory()->type(TagTypeEnum::Page)->count(2)
        ->sequence(
            ['name' => ['en' => 'Garden'], 'slug' => ['en' => 'garden']],
            ['name' => ['en' => 'Gardens'], 'slug' => ['en' => 'gardens']],
        )
        ->create();

    livewire(ListTags::class)
        ->selectTableRecords($tags)
        ->mountAction(TestAction::make('mergeTags')->table()->bulk())
        ->assertFormFieldExists('target_tag_id', static function (Select $field): bool {
            $labels = implode(' ', array_filter($field->getOptions(), is_string(...)));

            return str_contains($labels, 'Garden ') && str_contains($labels, 'Gardens ');
        });
});

it('offers the site tags for many pages when they have no name in the admin language', function (): void {
    Tag::factory()->type(TagTypeEnum::Page)->create(['name' => ['en' => 'Garden'], 'slug' => ['en' => 'garden']]);
    $page = Page::factory()->withTranslations()->create();

    livewire(ListPages::class)
        ->selectTableRecords([$page])
        ->mountAction(TestAction::make('managePageTags')->table()->bulk())
        ->assertFormFieldExists('tagsToAttach', static fn (TagsInput $field): bool => in_array('Garden', $field->getSuggestions(), true));
});
