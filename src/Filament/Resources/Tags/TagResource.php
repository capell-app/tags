<?php

declare(strict_types=1);

namespace Capell\Tags\Filament\Resources\Tags;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Concerns\HasConfiguredForm;
use Capell\Admin\Filament\Concerns\HasConfiguredTable;
use Capell\Admin\Filament\Concerns\HasNavigationBadge;
use Capell\Admin\Filament\ListKit\Contracts\DeclaresListKit;
use Capell\Admin\Filament\ListKit\ListKitChart;
use Capell\Admin\Filament\ListKit\ListKitTile;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Tags\Filament\Resources\Tags\Pages\CreateTag;
use Capell\Tags\Filament\Resources\Tags\Pages\EditTag;
use Capell\Tags\Filament\Resources\Tags\Pages\ListTags;
use Capell\Tags\Filament\Resources\Tags\RelationManagers\PagesRelationManager;
use Capell\Tags\Filament\Resources\Tags\Schemas\TagForm;
use Capell\Tags\Filament\Resources\Tags\Tables\TagsTable;
use Capell\Tags\Models\Tag;
use Capell\Tags\Providers\TagsServiceProvider;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Override;
use RuntimeException;

class TagResource extends Resource implements DeclaresListKit
{
    use HasConfiguredForm;
    use HasConfiguredTable;
    use HasNavigationBadge;
    use Translatable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Tag;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = true;

    protected static string $formConfigurator = TagForm::class;

    protected static string $tableConfigurator = TagsTable::class;

    #[Override]
    public static function form(Schema $configurator): Schema
    {
        return static::getFormConfigurator()::configure($configurator);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return static::getTableConfigurator()::configure($table);
    }

    /**
     * @return class-string<Tag>
     */
    #[Override]
    public static function getModel(): string
    {
        return Tag::class;
    }

    /** @return Builder<Model> */
    #[Override]
    public static function listKitQuery(): Builder
    {
        return static::getEloquentQuery()->setEagerLoads([]);
    }

    #[Override]
    public static function listKitTiles(): array
    {
        return [
            ListKitTile::make('total')
                ->label(__('capell-tags::table.all_tags'))
                ->icon('heroicon-o-tag'),
            ListKitTile::make('unused')
                ->label(__('capell-tags::table.unused_tags'))
                ->icon('heroicon-o-archive-box-x-mark')
                ->color('warning')
                ->query(fn (Builder $query): Builder => TagsTable::whereUnused($query))
                ->filters(['unused' => ['isActive' => true]]),
        ];
    }

    #[Override]
    public static function listKitChart(): ?ListKitChart
    {
        return null;
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Website;
    }

    /** @return array{section: string, about: string} how Capell's Settings screen lists this screen */
    public static function settingsScreen(): array
    {
        return ['section' => 'content', 'about' => (string) __('capell-tags::navigation.settings_screen_about')];
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-tags::navigation.tags');
    }

    #[Override]
    public static function getNavigationParentItem(): ?string
    {
        if (CapellCore::hasPackage('capell-app/blog') && CapellCore::getPackage('capell-app/blog')->isInstalled()) {
            return __('capell-blog::generic.articles');
        }

        return null;
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::getPackage(TagsServiceProvider::$packageName)->isInstalled();
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return self::applySiteScope(parent::getEloquentQuery());
    }

    #[Override]
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug'];
    }

    #[Override]
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return self::applySiteScope(parent::getGlobalSearchEloquentQuery())
            ->with(['site:id,name']);
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListTags::route('/'),
            'create' => CreateTag::route('/create'),
            'edit' => EditTag::route('/{record}/edit'),
        ];
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return __('capell-tags::generic.tags');
    }

    #[Override]
    public static function getRelations(): array
    {
        return [
            PagesRelationManager::class,
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function getTranslatableLocales(): array
    {
        $locales = Language::getLanguageLocales();

        if ($locales !== []) {
            return $locales;
        }

        throw new RuntimeException('At least one language must be defined to use translatable features.');
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private static function applySiteScope(Builder $query): Builder
    {
        $actor = auth()->user();

        if (! $actor instanceof Authenticatable || SiteScope::isGlobalActor($actor)) {
            return $query;
        }

        $assignedSiteIds = resolve(UserAccess::class)->assignedSiteIds($actor);

        return $query->where(function (Builder $query) use ($assignedSiteIds): void {
            $query->whereNull('site_id');

            if ($assignedSiteIds->isNotEmpty()) {
                $query->orWhereIn('site_id', $assignedSiteIds);
            }
        });
    }
}
