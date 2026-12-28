<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tags\Models\Taggable;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertModelMissing;
use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('tag');

beforeEach(function (): void {
    Language::factory()->default()->create();

    test()->actingAsAdmin();
});

test('can list tags', function (): void {
    $tags = Tag::factory()->count(5)->create();

    livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(5)
        ->assertCanSeeTableRecords($tags);
});

test('shows the languages of each tag with every column on', function (): void {
    Language::query()->firstOrFail()->update(['code' => 'en', 'name' => 'English', 'flag' => 'flag-4x3-gb']);
    $tag = Tag::factory()->createOne(['name' => ['en' => 'Sailing']]);

    livewire(ListTags::class)
        ->toggleAllTableColumns()
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$tag])
        ->assertSeeHtml('x-tooltip.raw="English"');
});

test('renders site tabs with counts and filters tags for a global admin', function (): void {
    $firstSite = Site::factory()->create(['name' => 'First tag site']);
    $secondSite = Site::factory()->create(['name' => 'Second tag site']);
    $firstSiteTags = Tag::factory()->count(2)->site($firstSite)->create();
    $secondSiteTags = Tag::factory()->count(3)->site($secondSite)->create();

    $component = livewire(ListTags::class)
        ->assertSuccessful()
        ->assertSee($firstSite->name)
        ->assertSee($secondSite->name);
    $instance = $component->instance();
    throw_unless($instance instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');

    $tabs = $instance->getCachedTabs();

    expect(array_keys($tabs))->toEqualCanonicalizing(['all', 'none', $firstSite->getKey(), $secondSite->getKey()])
        ->and($tabs[$firstSite->getKey()]->getBadge())->toBe('2')
        ->and($tabs[$secondSite->getKey()]->getBadge())->toBe('3');

    $component
        ->set('activeTab', (string) $firstSite->getKey())
        ->assertCountTableRecords(2)
        ->assertCanSeeTableRecords($firstSiteTags)
        ->assertCanNotSeeTableRecords($secondSiteTags);
});

test('limits site tabs and records to the assigned site for a scoped admin', function (): void {
    $assignedSite = Site::factory()->create(['name' => 'Assigned tag site']);
    $otherSite = Site::factory()->create(['name' => 'Other tag site']);
    $assignedTags = Tag::factory()->count(2)->site($assignedSite)->create();
    $otherTags = Tag::factory()->count(3)->site($otherSite)->create();

    $permissions = Utils::getConfig()->permissions;
    $permission = FilamentShield::defaultPermissionKeyBuilder(
        affix: 'view_any',
        separator: $permissions->separator,
        subject: 'Tag',
        case: $permissions->case,
    );
    Permission::findOrCreate($permission);
    $user = capell_test_instance(test()->createUserWithPermission($permission), User::class);
    $role = capell_test_instance(Role::findOrCreate('tags-site-viewer', 'web'), Role::class);
    $user->assignRoleForSite($assignedSite, $role);
    DB::table('model_has_roles')
        ->where('role_id', $role->getKey())
        ->where('model_type', $user->getMorphClass())
        ->where('model_id', $user->getKey())
        ->update(['team_id' => $assignedSite->getKey()]);
    test()->actingAs($user);

    $component = livewire(ListTags::class)
        ->assertSuccessful()
        ->assertSee($assignedSite->name)
        ->assertCountTableRecords(2)
        ->assertCanSeeTableRecords($assignedTags)
        ->assertCanNotSeeTableRecords($otherTags);
    $instance = $component->instance();
    throw_unless($instance instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');

    expect(array_keys($instance->getCachedTabs()))
        ->toEqualCanonicalizing(['all', 'none', $assignedSite->getKey()])
        ->not->toContain($otherSite->getKey());
});

test('bulk delete removes only the selected tags a site-scoped editor may delete', function (): void {
    $assignedSite = Site::factory()->create(['name' => 'Assigned tag site']);
    $ownTag = Tag::factory()->site($assignedSite)->create();
    $sharedTag = Tag::factory()->create(['site_id' => null]);

    $permissions = Utils::getConfig()->permissions;
    $names = array_map(static fn (string $affix): string => FilamentShield::defaultPermissionKeyBuilder(
        affix: $affix,
        separator: $permissions->separator,
        subject: 'Tag',
        case: $permissions->case,
    ), ['view_any', 'view', 'delete', 'delete_any']);
    foreach ($names as $name) {
        Permission::findOrCreate($name);
    }

    $user = capell_test_instance(test()->createUserWithPermission($names[0]), User::class);
    $user->givePermissionTo($names);

    $role = capell_test_instance(Role::findOrCreate('tags-site-editor', 'web'), Role::class);
    $user->assignRoleForSite($assignedSite, $role);
    DB::table('model_has_roles')
        ->where('role_id', $role->getKey())
        ->where('model_type', $user->getMorphClass())
        ->where('model_id', $user->getKey())
        ->update(['team_id' => $assignedSite->getKey()]);
    test()->actingAs($user);

    livewire(ListTags::class)
        ->assertCanSeeTableRecords([$ownTag, $sharedTag])
        ->selectTableRecords([$ownTag, $sharedTag])
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

    expect(Tag::query()->whereKey($ownTag->getKey())->exists())->toBeFalse()
        ->and(Tag::query()->whereKey($sharedTag->getKey())->exists())->toBeTrue();
});

test('can search tags', function (): void {
    $tags = Tag::factory()
        ->sequence(fn (Sequence $sequence): array => ['name' => sprintf('Language(%d)', $sequence->index)])
        ->count(3)
        ->create();

    $name = $tags->random()->name;

    livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(3)
        ->searchTable($name)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords($tags->where('name', $name))
        ->assertCanNotSeeTableRecords($tags->where('name', '!=', $name));
});

test('uses filter-safe empty-state copy when the status filter excludes an existing tag', function (): void {
    $tag = Tag::factory()->create(['status' => true]);

    $component = livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(1)
        ->filterTable('status', false)
        ->assertCountTableRecords(0);
    $instance = $component->instance();
    throw_unless($instance instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');

    expect($tag->exists)->toBeTrue()
        ->and($instance->getTable()->getEmptyStateHeading())->toBe('No tags found')
        ->and($instance->getTable()->getEmptyStateDescription())
        ->toBe('No tags match the current selection. Try adjusting your search or filters.');
});

test('searches tags in the active table locale', function (): void {
    Language::factory()->german()->create();

    $translatedTag = Tag::factory()->create([
        'name' => [
            'en' => 'Architecture',
            'de' => 'Architektur',
        ],
        'slug' => [
            'en' => 'architecture',
            'de' => 'architektur',
        ],
    ]);

    $englishOnlyTag = Tag::factory()->create([
        'name' => ['en' => 'Translation'],
        'slug' => ['en' => 'translation'],
    ]);

    livewire(ListTags::class)
        ->assertSuccessful()
        ->set('activeLocale', 'de')
        ->searchTable('Architektur')
        ->assertCanSeeTableRecords([$translatedTag])
        ->assertCanNotSeeTableRecords([$englishOnlyTag]);
});

test('can sort tags', function (): void {
    $tags = Tag::factory()->count(5)->create();

    livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(5)
        ->sortTable('name')
        ->assertCanSeeTableRecords($tags->sortBy('name'), inOrder: true);
});

test('can replicate tag', function (): void {
    $tag = Tag::factory()->create();

    $name = $tag->name . ' (copy)';
    $slug = str($name)->slug();

    livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(1)
        ->callAction(
            TestAction::make(ReplicateAction::class)->table($tag),
            data: [
                'name' => $name,
                'slug' => $slug,
            ],
        )
        ->assertHasNoFormErrors()
        ->assertCountTableRecords(2);

    assertDatabaseHas('tags', [
        'name' => json_encode(['en' => $name]),
        'slug' => json_encode(['en' => $slug]),
    ]);
});

test('can delete tag', function (): void {
    $tag = Tag::factory()->create();

    livewire(ListTags::class)
        ->assertSuccessful()
        ->assertCountTableRecords(1)
        ->callAction(TestAction::make(DeleteAction::class)->table($tag))
        ->assertHasNoFormErrors()
        ->assertCountTableRecords(0);

    expect(fn () => $tag->refresh())->toThrow(ModelNotFoundException::class);
});

test('can group delete tags', function (): void {
    $tags = Tag::factory()->count(5)->create();

    livewire(ListTags::class)
        ->assertSuccessful()
        ->selectTableRecords($tags)
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->assertHasNoFormErrors();

    foreach ($tags as $tag) {
        assertModelMissing($tag);
    }
});

test('explicitly authorizes the destructive tag merge action', function (): void {
    $component = livewire(ListTags::class)->assertSuccessful()->instance();
    throw_unless($component instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');
    $action = $component->getTable()->getBulkAction('mergeTags');

    expect($action)->not->toBeNull()
        ->and($action?->isAuthorized())->toBeTrue();

    $permissions = Utils::getConfig()->permissions;
    $permission = FilamentShield::defaultPermissionKeyBuilder(
        affix: 'view_any',
        separator: $permissions->separator,
        subject: 'Tag',
        case: $permissions->case,
    );
    Permission::findOrCreate($permission);
    $user = test()->createUserWithPermission($permission);
    test()->actingAs($user);

    $component = livewire(ListTags::class)->assertSuccessful()->instance();
    throw_unless($component instanceof ListTags, RuntimeException::class, 'Expected the ListTags component.');
    $action = $component->getTable()->getBulkAction('mergeTags');

    expect($action?->isAuthorized())->toBeFalse();
});

it('requires a server review before applying a bulk merge', function (): void {
    $tags = Tag::factory()->type(TagTypeEnum::Page)->count(2)->create();
    livewire(ListTags::class)
        ->selectTableRecords($tags)
        ->callAction(TestAction::make('mergeTags')->table()->bulk(), data: ['target_tag_id' => $tags[0]->id])
        ->assertHasErrors();
    expect(Tag::query()->whereKey($tags->modelKeys())->count())->toBe(2);
});

it('opens an actor scoped usage summary from the total column', function (): void {
    $tag = Tag::factory()->create();
    $component = livewire(ListTags::class)->mountAction(TestAction::make('tagUsage')->table($tag));
    $instance = $component->instance();
    throw_unless($instance instanceof ListTags, RuntimeException::class, 'Expected tag listing');
    $content = $instance->getMountedAction()?->getModalContent();
    throw_unless($content instanceof View, RuntimeException::class, 'Expected usage view');
    expect($content->render())->toContain(__('capell-tags::generic.usage_empty'));
});

it('downloads the tag usage as a CSV from the row actions', function (): void {
    // Bug caught: the export action is wired to the wrong record or not authorised, so editors get no file or someone else's usage.
    $tag = Tag::factory()->create();
    Taggable::query()->create(['tag_id' => $tag->id, 'taggable_type' => 'unavailable', 'taggable_id' => 7, 'workspace_id' => 0]);

    livewire(ListTags::class)
        ->callAction(TestAction::make('exportTagUsage')->table($tag))
        ->assertHasNoActionErrors()
        ->assertFileDownloaded(sprintf('tag-%d-usage.csv', $tag->id));
});

it('previews then applies the selected merge and clears the review', function (): void {
    $tags = Tag::factory()->type(TagTypeEnum::Page)->count(2)->create();
    Taggable::query()->create(['tag_id' => $tags[0]->id, 'taggable_type' => 'unavailable', 'taggable_id' => 7, 'workspace_id' => 1]);
    Taggable::query()->create(['tag_id' => $tags[1]->id, 'taggable_type' => 'unavailable', 'taggable_id' => 7, 'workspace_id' => 2]);
    $component = livewire(ListTags::class)
        ->selectTableRecords($tags)
        ->mountAction(TestAction::make('mergeTags')->table()->bulk())
        ->fillForm(['target_tag_id' => $tags[0]->id])
        ->goToNextWizardStep()
        ->assertHasNoErrors();
    expect($component->instance()->getSchema($component->instance()->getMountedActionSchemaName() ?? throw new RuntimeException('Expected action schema'))?->toHtml())
        ->toContain(__('capell-tags::generic.merge_aliases'))
        ->toContain(__('capell-tags::generic.merge_affected', ['count' => 1]))
        ->toContain(__('capell-tags::generic.merge_duplicates', ['count' => 1]));
    expect($component->get('mergeReviewFingerprint'))->toBeString();
    expect(Tag::query()->whereKey($tags->modelKeys())->count())->toBe(2);
    $component->callMountedAction()->assertHasNoErrors()->assertSet('mergeReviewFingerprint', null);
    expect(Tag::query()->whereKey($tags->modelKeys())->count())->toBe(1);
});

it('invalidates a mounted review when its source changes before apply', function (): void {
    $tags = Tag::factory()->type(TagTypeEnum::Page)->count(2)->create();
    $component = livewire(ListTags::class)
        ->selectTableRecords($tags)
        ->mountAction(TestAction::make('mergeTags')->table()->bulk())
        ->fillForm(['target_tag_id' => $tags[0]->id])
        ->goToNextWizardStep()->assertHasNoErrors();
    $tags[1]->forceFill(['featured' => ! $tags[1]->featured])->save();
    $component->callMountedAction()->assertHasErrors();
    expect(Tag::query()->whereKey($tags->modelKeys())->count())->toBe(2);
});

test('names the empty tags list, and says nothing matches only when a search is set', function (): void {
    livewire(ListTags::class)
        ->assertSee('No tags yet')
        ->assertDontSee('Nothing matches your search or filters')
        ->searchTable('no-such-tag')
        ->assertSee('Nothing matches your search or filters');
});
