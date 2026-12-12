<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\CreateTag;
use Capell\Tags\Filament\Resources\Tags\Pages\EditTag;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class)
    ->group('tag');

beforeEach(function (): void {
    Language::factory()->default()->create();

    test()->actingAsAdmin();
});

/**
 * @return list<Component>
 */
function tagFormLayoutComponents(Schema $schema): array
{
    $components = [];

    foreach ($schema->getComponents(withHidden: false) as $component) {
        if (! $component instanceof Component) {
            continue;
        }

        $components[] = $component;

        foreach ($component->getChildSchemas() as $childSchema) {
            array_push($components, ...tagFormLayoutComponents($childSchema));
        }
    }

    return $components;
}

/**
 * @return list<string>
 */
function tagFormLayoutFieldNames(Schema $schema): array
{
    return array_values(array_map(
        static fn (Field $field): string => $field->getName(),
        array_filter(tagFormLayoutComponents($schema), static fn (Component $component): bool => $component instanceof Field),
    ));
}

test('the create form shows name, slug, type and featured, with site and active in a collapsed More section', function (): void {
    $page = livewire(CreateTag::class)->assertSuccessful()->instance();
    throw_unless($page instanceof CreateTag, RuntimeException::class, 'Expected the CreateTag page.');
    $form = $page->getSchema('form');

    throw_unless($form instanceof Schema, RuntimeException::class, 'Expected the tag form schema.');

    $more = collect(tagFormLayoutComponents($form))
        ->first(fn (Component $component): bool => $component instanceof Section
            && $component->getHeading() === __('capell-tags::form.more'));

    expect($more)->toBeInstanceOf(Section::class);
    throw_unless($more instanceof Section, RuntimeException::class, 'Expected the More section.');

    $moreFields = [];
    foreach ($more->getChildSchemas() as $childSchema) {
        array_push($moreFields, ...tagFormLayoutFieldNames($childSchema));
    }

    expect($more->isCollapsed())->toBeTrue()
        ->and($moreFields)->toEqualCanonicalizing(['site_id', 'status'])
        ->and(array_values(array_diff(tagFormLayoutFieldNames($form), $moreFields)))
        ->toBe(['name', 'slug', 'type', 'featured']);
});

test('the tag form has no card inside another card', function (string $operation): void {
    $tag = Tag::factory()->create();
    $page = $operation === 'create'
        ? livewire(CreateTag::class)
        : livewire(EditTag::class, ['record' => $tag->getRouteKey()]);

    $instance = $page->assertSuccessful()->instance();
    throw_unless($instance instanceof CreateTag || $instance instanceof EditTag, RuntimeException::class, 'Expected a Tag form page.');
    $form = $instance->getSchema('form');
    throw_unless($form instanceof Schema, RuntimeException::class, 'Expected the tag form schema.');

    foreach (tagFormLayoutComponents($form) as $component) {
        if (! $component instanceof Section || ! $component->isContained()) {
            continue;
        }

        $nestedCards = [];
        foreach ($component->getChildSchemas() as $childSchema) {
            foreach (tagFormLayoutComponents($childSchema) as $child) {
                if ($child instanceof Section && $child->isContained()) {
                    $nestedCards[] = $child->getHeading();
                }
            }
        }

        expect($nestedCards)->toBe([]);
    }
})->with(['create', 'edit']);

test('new tag opens as a modal on the tags list and creates the tag', function (): void {
    $list = livewire(ListTags::class)->assertSuccessful();
    $instance = $list->instance();
    throw_unless($instance instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');

    expect($instance->getAction('create')?->getUrl())->toBeNull();

    $list->mountAction('create')
        ->assertActionMounted('create')
        ->fillForm(['name' => 'Live Music', 'slug' => 'live-music', 'type' => TagTypeEnum::Page->value])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $created = Tag::query()->sole();

    expect($created->getTranslation('name', 'en'))->toBe('Live Music')
        ->and($created->getTranslation('slug', 'en'))->toBe('live-music');
});
