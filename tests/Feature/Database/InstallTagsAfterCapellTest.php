<?php

declare(strict_types=1);

use Capell\Core\Actions\Install\PublishPackageMigrationsAction;
use Capell\Core\Actions\Install\PublishVendorMigrationsAction;
use Capell\Core\Actions\Install\RunArtisanCommandAction;
use Capell\Core\Actions\Install\RunMigrationsAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\TableName;
use Capell\Tags\Actions\InstallTagsPackageAction;
use Capell\Tests\Support\Concerns\UsesIsolatedMigrationDatabase;
use Illuminate\Support\Facades\Schema;

uses(UsesIsolatedMigrationDatabase::class);

it('gives the tag tables every column when Tags is added to a site that has no tag tables', function (): void {
    Schema::dropIfExists('taggables');
    Schema::dropIfExists('tags');

    // Core runs these before the install action. With no table there is nothing for them to change.
    foreach (glob(dirname(__DIR__, 3) . '/database/migrations/*.php') ?: [] as $file) {
        (require $file)->up();
    }

    expect(Schema::hasTable('tags'))->toBeFalse();

    // Stand-ins for Core's install steps: they are final, so they cannot be mocked. Publishing writes into the shared
    // test application, and migrating here only has the vendor's own table migration left to run.
    $publishedVendorMigrations = new ArrayObject;
    $nothing = new class
    {
        public function handle(mixed ...$arguments): void {}
    };
    app()->instance(RunArtisanCommandAction::class, $nothing);
    app()->instance(PublishPackageMigrationsAction::class, $nothing);
    app()->instance(PublishVendorMigrationsAction::class, new readonly class($publishedVendorMigrations)
    {
        /** @param ArrayObject<int, string> $published */
        public function __construct(private ArrayObject $published) {}

        /** @param list<string> $only */
        public function handle(mixed $reporter, array $only = []): void
        {
            foreach ($only as $name) {
                $this->published->append($name);
            }
        }
    });
    app()->instance(RunMigrationsAction::class, new class
    {
        public function handle(mixed ...$arguments): void
        {
            (require dirname(__DIR__, 5) . '/vendor/spatie/laravel-tags/database/migrations/create_tag_tables.php.stub')->up();
        }
    });

    InstallTagsPackageAction::run(CapellCore::getPackage('capell-app/tags'));

    expect(Schema::hasColumns('tags', ['workspace_id', 'featured', 'site_id', 'merged_slug_aliases', 'status']))->toBeTrue()
        ->and(Schema::hasColumn('taggables', 'workspace_id'))->toBeTrue()
        ->and(Schema::hasIndex('tags', ['type', 'site_id']))->toBeTrue()
        // Core dates this file before the package's own migrations, so a copy of the site that runs them together works.
        ->and($publishedVendorMigrations->getArrayCopy())->toBe(['create_tag_tables']);
});

it('stops before changing anything when Capell has not created its own tables', function (): void {
    Schema::dropIfExists('taggables');
    Schema::dropIfExists('tags');
    Schema::disableForeignKeyConstraints();
    Schema::drop(TableName::resolve('sites'));

    expect(function (): void {
        InstallTagsPackageAction::run(CapellCore::getPackage('capell-app/tags'));
    })
        ->toThrow(RuntimeException::class, 'the "sites" table is missing')
        ->and(Schema::hasTable('tags'))->toBeFalse();
});
