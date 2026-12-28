<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Support\PackageRegistry\CapellPackageRegistry;
use Capell\Tags\Filament\Resources\Tags\TagResource;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Arr;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    test()->actingAsAdmin();
    Language::factory()->create();

    // Blog is not among what Tags requires, so a site that asks for Tags alone has no such package at all.
    $registry = resolve(CapellPackageRegistry::class);
    $packages = new ReflectionProperty($registry, 'packages');
    $registered = $packages->getValue($registry);
    throw_unless(is_array($registered), LogicException::class, 'Expected the registry to hold its packages.');
    $packages->setValue($registry, Arr::except($registered, 'capell-app/blog'));
    CapellCore::clearExtensionCache();
});

it('has its own entry in the menu on a site without Blog', function (): void {
    expect(CapellCore::hasPackage('capell-app/blog'))->toBeFalse()
        ->and(TagResource::shouldRegisterNavigation())->toBeTrue()
        ->and(TagResource::getNavigationParentItem())->toBeNull()
        ->and(TagResource::getNavigationItems())->toHaveCount(1);

    $this->get(TagResource::getUrl())->assertOk()->assertSee(TagResource::getNavigationLabel());
});

it('goes under Articles only while Blog is installed', function (bool $installed): void {
    CapellCore::forcePackageInstalled('capell-app/blog', $installed);

    expect(TagResource::getNavigationParentItem())->toBe($installed ? __('capell-blog::generic.articles') : null);
})->with(['installed' => true, 'in the project but not installed' => false]);
