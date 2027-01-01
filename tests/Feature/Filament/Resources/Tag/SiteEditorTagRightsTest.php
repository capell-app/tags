<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Filament\Resources\Tags\Pages\CreateTag;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Models\Tag;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('tag');

// A tag without a site is shared by every site. Somebody who looks after every site changes it, in the list too.

beforeEach(function (): void {
    Language::factory()->default()->create();
});

/** @param list<string> $affixes */
function actAsTagEditorOfSite(Site $site, array $affixes): void
{
    $permissions = Utils::getConfig()->permissions;
    $names = array_map(static fn (string $affix): string => FilamentShield::defaultPermissionKeyBuilder(
        affix: $affix,
        separator: $permissions->separator,
        subject: 'Tag',
        case: $permissions->case,
    ), $affixes);

    foreach ($names as $name) {
        Permission::findOrCreate($name);
    }

    $user = capell_test_instance(test()->createUserWithPermission($names[0]), User::class);
    $user->givePermissionTo($names);

    $role = capell_test_instance(Role::findOrCreate('tags-one-site-editor', 'web'), Role::class);
    $user->assignRoleForSite($site, $role);
    DB::table('model_has_roles')
        ->where('role_id', $role->getKey())
        ->where('model_type', $user->getMorphClass())
        ->where('model_id', $user->getKey())
        ->update(['team_id' => $site->getKey()]);

    test()->actingAs($user);
}

it('lets an editor of one site feature only the tags of that site from the list', function (): void {
    $site = Site::factory()->create();
    $ownTag = Tag::factory()->site($site)->create(['featured' => false]);
    $sharedTag = Tag::factory()->create(['site_id' => null, 'featured' => false]);
    actAsTagEditorOfSite($site, ['view_any', 'view', 'update']);

    livewire(ListTags::class)
        ->assertCanSeeTableRecords([$ownTag, $sharedTag])
        ->call('updateTableColumnState', 'featured', (string) $ownTag->id, true)
        ->call('updateTableColumnState', 'featured', (string) $sharedTag->id, true);

    expect($ownTag->refresh()->featured)->toBeTrue()
        ->and($sharedTag->refresh()->featured)->toBeFalse();
});

it('keeps the featured switch of the list for those who may change the tag', function (): void {
    $site = Site::factory()->create();
    $tag = Tag::factory()->site($site)->create(['featured' => false]);
    actAsTagEditorOfSite($site, ['view_any', 'view']);

    livewire(ListTags::class)
        ->call('updateTableColumnState', 'featured', (string) $tag->id, true);

    expect($tag->refresh()->featured)->toBeFalse();
});

it('asks an editor of one site which site a new tag belongs to', function (): void {
    $site = Site::factory()->create();
    actAsTagEditorOfSite($site, ['view_any', 'view', 'create']);

    livewire(CreateTag::class)
        ->fillForm(['name' => 'Garden', 'slug' => 'garden', 'type' => TagTypeEnum::Page->value, 'site_id' => null])
        ->call('create')
        ->assertHasFormErrors(['site_id' => 'required']);

    expect(Tag::query()->count())->toBe(0);
});
