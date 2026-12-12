<?php

declare(strict_types=1);

namespace Capell\Tags\Filament\Resources\Tags\Pages;

use Capell\Admin\Filament\Actions\CreateAction;
use Capell\Admin\Filament\Concerns\HasSiteTableFilterTabs;
use Capell\Admin\Filament\ListKit\Contracts\DeclaresListKit;
use Capell\Admin\Filament\ListKit\ListKit;
use Capell\Admin\Support\AdminSurfaceLookup;
use Capell\Tags\Enums\ResourceEnum;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ListRecords\Concerns\Translatable;
use Livewire\Attributes\Locked;
use Override;

class ListTags extends ListRecords
{
    use HasSiteTableFilterTabs;
    use Translatable;

    #[Locked]
    public ?string $mergeReviewFingerprint = null;

    protected string $siteRelation = 'tags';

    #[Override]
    public static function getResource(): string
    {
        return AdminSurfaceLookup::resource(ResourceEnum::Tag);
    }

    #[Override]
    public function getSubheading(): string|Htmlable|null
    {
        return __('capell-tags::generic.tags_info');
    }

    #[Override]
    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->redirectAfterCreate(),
            LocaleSwitcher::make(),
        ];
    }

    #[Override]
    protected function getHeaderWidgets(): array
    {
        /** @var class-string<DeclaresListKit&\Filament\Resources\Resource> $resource */
        $resource = static::getResource();

        return ListKit::headerWidgets($resource);
    }
}
