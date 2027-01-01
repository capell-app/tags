<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Extenders\PageTableExtender;
use Capell\Tags\Filament\Actions\ManagePageTagsBulkAction;
use Capell\Tags\Filament\Extenders\PageTagsPageTableExtender;
use Filament\Actions\BulkAction;

it('registers page tags through the page table extender contract', function (): void {
    $extenders = collect(app()->tagged(PageTableExtender::TAG))
        ->map(fn (PageTableExtender $extender): string => $extender::class);

    expect($extenders)->toContain(PageTagsPageTableExtender::class);
});

it('contributes the manage page tags bulk action', function (): void {
    $actionNames = collect((new PageTagsPageTableExtender)->getBulkActions())
        ->map(fn (BulkAction $action): string => $action->getName() ?? '')
        ->all();

    expect($actionNames)->toBe(['managePageTags'])
        ->and(ManagePageTagsBulkAction::make()->getName())->toBe('managePageTags')
        ->and(ManagePageTagsBulkAction::make()->isAuthorized())->toBeTrue();
});
