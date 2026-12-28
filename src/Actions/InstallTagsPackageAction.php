<?php

declare(strict_types=1);

namespace Capell\Tags\Actions;

use Capell\Core\Actions\Install\PublishPackageMigrationsAction;
use Capell\Core\Actions\Install\PublishVendorMigrationsAction;
use Capell\Core\Actions\Install\RunArtisanCommandAction;
use Capell\Core\Actions\Install\RunMigrationsAction;
use Capell\Core\Contracts\PackageLifecycleAction;
use Capell\Core\Contracts\ProgressReporter;
use Capell\Core\Data\PackageData;
use Capell\Core\Support\Install\NullProgressReporter;
use Capell\Core\Support\Migration\MigrationFileScanner;
use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

final class InstallTagsPackageAction implements PackageLifecycleAction
{
    use AsFake;
    use AsObject;

    public function handle(PackageData $package, array $arguments = [], ?ProgressReporter $reporter = null): void
    {
        $reporter ??= new NullProgressReporter;

        // A tag can belong to a site. Without that table a server database stops halfway through adding the link, and a
        // later run would take the half-added column for a finished one.
        throw_unless(
            Schema::hasTable(TableName::resolve('sites')),
            RuntimeException::class,
            'Capell Tags cannot be installed yet: the "sites" table is missing. Run "php artisan migrate" to create Capell\'s own tables, then try again.',
        );

        RunArtisanCommandAction::run('vendor:publish', ['--tag' => 'capell-tags-config'], $reporter);
        $this->publishVendorTagMigrations($reporter);

        PublishPackageMigrationsAction::run(new Collection([$package->name => $package]), $reporter, true, false);
        RunMigrationsAction::run($reporter);
        $this->addColumnsMissedBeforeTheTableExisted($package);

        $reporter->report('Capell Tags installed successfully.');
    }

    private function publishVendorTagMigrations(ProgressReporter $reporter): void
    {
        if (Schema::hasTable('tags') || Schema::hasTable('taggables')) {
            return;
        }

        // Core gives the file a date before this package's own migrations, so another copy of the site that runs them
        // all together, such as production, creates the table first.
        PublishVendorMigrationsAction::run($reporter, only: ['create_tag_tables']);
    }

    /**
     * Core runs a package's migrations before its install action. On a site without the tag tables they find nothing
     * to change and are recorded as done, so the tables created here would never get those columns. Each one checks
     * what is already there, so running it again on a complete table changes nothing.
     */
    private function addColumnsMissedBeforeTheTableExisted(PackageData $package): void
    {
        foreach (MigrationFileScanner::names($package->path . '/database/migrations') as $name) {
            $migration = require $package->path . '/database/migrations/' . $name . '.php';

            throw_unless($migration instanceof Migration && method_exists($migration, 'up'), RuntimeException::class, sprintf('Tags migration %s cannot be run.', $name));

            $migration->up();
        }
    }
}
