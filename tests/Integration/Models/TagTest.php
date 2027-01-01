<?php

declare(strict_types=1);

use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Tags\Models\Tag;
use Capell\Tags\Models\Taggable;
use Capell\Tags\Tests\Fixtures\Models\BinnablePage;
use Capell\Tags\Tests\Fixtures\Models\TaggablePage;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

it('belongs to a site', function (): void {
    $site = Site::factory()->create();
    $tag = Tag::factory()->create(['site_id' => $site->id]);

    expect($tag->site)->toBeInstanceOf(Site::class)
        ->and($tag->site->id)->toBe($site->id);
});

it('has featured and status attributes', function (): void {
    $tag = Tag::factory()->create(['featured' => true, 'status' => false]);

    expect($tag->featured)->toBeTrue()
        ->and($tag->status)->toBeFalse();
});

it('can be attached to pages', function (): void {
    $tag = Tag::factory()->create();
    $page = Page::factory()->create();

    $tag->pages()->attach($page);

    expect($tag->pages)->toHaveCount(1)
        ->and($tag->pages->first()->id)->toBe($page->id);
});

it('builds a fallback tag URL when the tag page URL is not loaded', function (): void {
    $language = Language::factory()->english()->create();
    $tag = Tag::factory()->create([
        'slug' => ['en' => 'launch-news'],
    ]);
    $tagPage = Page::factory()->create();
    $slug = $tag->getTranslation('slug', 'en');

    expect($tag->getUrl($tagPage, $language))->toBe('/' . $slug);
});

it('builds tag URLs from loaded page URLs and wildcard paths', function (): void {
    $language = Language::factory()->english()->create();
    $site = Site::factory()
        ->language($language)
        ->withTranslations(
            languages: $language,
            siteDomainData: [
                'default' => true,
                'domain' => 'tags.example.test',
                'path' => null,
                'scheme' => 'https',
            ],
        )
        ->create();
    $tagPage = Page::factory()->site($site)->create();
    $pageUrl = PageUrl::factory()
        ->page($tagPage)
        ->site($site)
        ->language($language)
        ->create(['url' => '/topics/*/articles'])
        ->load('siteDomain');
    $tag = Tag::factory()->create([
        'slug' => ['en' => 'launch-news'],
    ]);
    $slug = $tag->getTranslation('slug', 'en');

    $tagPage->setRelation('pageUrl', $pageUrl);

    expect($tag->getUrl($tagPage, $language))->toBe('https://tags.example.test/topics/' . $slug . '/articles');
});

it('cascades taggable rows when deleting one shared tag', function (): void {
    $page = Page::factory()->create();
    $deletedTag = Tag::factory()->create();
    $retainedTag = Tag::factory()->create();

    $deletedTag->pages()->attach($page);
    $retainedTag->pages()->attach($page);

    $deletedTag->delete();

    expect(Tag::query()->whereKey($deletedTag->getKey())->exists())->toBeFalse()
        ->and(Tag::query()->whereKey($retainedTag->getKey())->exists())->toBeTrue()
        ->and(Page::query()->whereKey($page->getKey())->exists())->toBeTrue()
        ->and(Taggable::query()->where('tag_id', $deletedTag->getKey())->exists())->toBeFalse()
        ->and(Taggable::query()->where('tag_id', $retainedTag->getKey())->count())->toBe(1);
});

it('detaches taggable rows when deleting one tagged model', function (): void {
    Relation::morphMap(['tags-test-taggable-page' => TaggablePage::class], merge: true);

    $tag = Tag::factory()->create();
    $deletedPage = taggablePageFixture(Page::factory()->create());
    $retainedPage = taggablePageFixture(Page::factory()->create());

    $deletedPage->tags()->attach($tag);
    $retainedPage->tags()->attach($tag);

    $deletedPage->delete();

    expect(Tag::query()->whereKey($tag->getKey())->exists())->toBeTrue()
        ->and(Taggable::query()
            ->where('taggable_type', $deletedPage->getMorphClass())
            ->where('taggable_id', $deletedPage->getKey())
            ->exists())->toBeFalse()
        ->and(Taggable::query()
            ->where('taggable_type', $retainedPage->getMorphClass())
            ->where('taggable_id', $retainedPage->getKey())
            ->count())->toBe(1);
});

it('keeps the tags of a record in the bin, and takes them off once it is deleted for good', function (): void {
    Relation::morphMap(['tags-test-binnable-page' => BinnablePage::class], merge: true);

    $tag = Tag::factory()->create();
    [$binned, $neighbour] = Page::factory()->count(2)->create()->map(static fn (Page $page): BinnablePage => BinnablePage::query()->whereKey($page->getKey())->sole())->all();
    $binned->tags()->attach($tag);
    $neighbour->tags()->attach($tag);

    $binned->delete();
    $binned->restore();

    expect($binned->fresh()?->tags->modelKeys())->toBe([$tag->getKey()]);

    $binned->delete();
    $binned->forceDelete();

    expect(Taggable::query()->where('tag_id', $tag->getKey())->pluck('taggable_id')->all())->toBe([$neighbour->getKey()]);
});

it('puts tags given to a new record on it once it is stored', function (): void {
    Relation::morphMap(['tags-test-binnable-page' => BinnablePage::class], merge: true);

    $tag = Tag::factory()->create();
    $attributes = Arr::except(Page::factory()->create()->getAttributes(), ['id', 'uuid']);

    $record = new BinnablePage()->forceFill([...$attributes, 'uuid' => (string) Str::uuid(), 'tags' => [$tag]]);
    $record->save();

    expect($record->fresh()?->tags->modelKeys())->toBe([$tag->getKey()]);
});

it('persists missing locale translations when falling back to the default locale', function (): void {
    app()->setLocale('en');

    $tag = Tag::factory()->create([
        'name' => ['en' => 'Latest News'],
        'slug' => ['en' => 'latest-news'],
        'type' => 'page',
    ]);

    $resolvedTag = Tag::findOrCreateFromString('Latest News', 'page', 'cy');
    $resolvedTag->refresh();

    expect($resolvedTag->getKey())->toBe($tag->getKey())
        ->and($resolvedTag->getTranslation('name', 'cy'))->toBe('Latest News')
        ->and($resolvedTag->getTranslation('slug', 'cy'))->toBe('latest-news');
});

it('creates tags for the owning site when site context is supplied', function (): void {
    app()->setLocale('en');

    $site = Site::factory()->withTranslations()->create();

    Tag::findOrCreateForSite(['Scoped News'], 'page', 'en', (int) $site->getKey());

    $tag = Tag::query()->where('type', 'page')->firstOrFail();

    expect($tag->site_id)->toBe($site->getKey());
});

it('reuses intentionally global tags instead of creating duplicate site tags', function (): void {
    app()->setLocale('en');

    $site = Site::factory()->withTranslations()->create();
    $globalTag = Tag::factory()->create([
        'name' => ['en' => 'Shared News'],
        'slug' => ['en' => 'shared-news'],
        'site_id' => null,
        'type' => 'page',
    ]);

    $resolvedTags = Tag::findOrCreateForSite(['Shared News'], 'page', 'en', (int) $site->getKey());

    expect(Tag::query()->count())->toBe(1)
        ->and($resolvedTags->pluck('id')->all())->toBe([$globalTag->getKey()]);
});

it('rejects duplicate slugs within the same type and site scope', function (): void {
    $site = Site::factory()->withTranslations()->create();

    Tag::factory()->create([
        'slug' => ['en' => 'scoped-topic'],
        'site_id' => $site->getKey(),
        'type' => 'page',
    ]);

    expect(fn (): Tag => Tag::factory()->create([
        'slug' => ['en' => 'scoped-topic'],
        'site_id' => $site->getKey(),
        'type' => 'page',
    ]))->toThrow(ValidationException::class);
});

it('allows matching slugs across different site scopes', function (): void {
    $firstSite = Site::factory()->withTranslations()->create();
    $secondSite = Site::factory()->withTranslations()->create();

    Tag::factory()->create([
        'slug' => ['en' => 'shared-site-topic'],
        'site_id' => $firstSite->getKey(),
        'type' => 'page',
    ]);

    $tag = Tag::factory()->create([
        'slug' => ['en' => 'shared-site-topic'],
        'site_id' => $secondSite->getKey(),
        'type' => 'page',
    ]);

    expect($tag->site_id)->toBe($secondSite->getKey());
});

it('keeps the address an owner typed, and keeps it when the tag is renamed', function (): void {
    Language::factory()->english()->create();
    $tag = Tag::factory()->create([
        'name' => ['en' => 'Search engine optimisation'],
        'slug' => ['en' => 'seo'],
    ]);

    expect($tag->refresh()->getTranslation('slug', 'en', false))->toBe('seo');

    $tag->setTranslation('name', 'en', 'Being found')->save();

    expect($tag->refresh()->getTranslation('slug', 'en', false))->toBe('seo');
});

it('gives a copy of a tag an address of its own in every language', function (): void {
    $tag = Tag::factory()->createOne([
        'name' => ['en' => 'News', 'de' => 'Neuigkeiten'],
        'slug' => ['en' => 'news', 'de' => 'neuigkeiten'],
    ]);
    $tag->setTranslation('name', 'en', 'News (copy)');

    $copy = $tag->replicate();
    $copy->save();

    expect($copy->refresh()->getTranslations('slug'))->toBe(['en' => 'news-copy', 'de' => 'neuigkeiten-2'])
        ->and($tag->refresh()->getTranslations('slug'))->toBe(['en' => 'news', 'de' => 'neuigkeiten']);
});

it('still makes an address for a tag that has none', function (): void {
    Language::factory()->english()->create();
    $tag = Tag::query()->create(['name' => ['en' => 'Product news'], 'type' => 'page']);

    expect($tag->refresh()->getTranslation('slug', 'en', false))->toBe('product-news');
});

it('reuses a tag typed in another case instead of refusing the save', function (string $typed): void {
    app()->setLocale('en');
    Language::factory()->english()->create();
    $site = Site::factory()->create();
    $tag = Tag::factory()->site($site)->create([
        'name' => ['en' => 'Garden news'],
        'slug' => ['en' => 'garden-news'],
        'type' => 'page',
    ]);

    $resolved = Tag::findOrCreateForSite([$typed], 'page', 'en', $site->id);

    expect($resolved->pluck('id')->all())->toBe([$tag->id])
        ->and(Tag::query()->count())->toBe(1);
})->with(['GARDEN NEWS', 'garden News', ' Garden news ']);

it('gives two different names that shorten to one address an address each', function (): void {
    app()->setLocale('en');
    Language::factory()->english()->create();
    $site = Site::factory()->create();

    Tag::findOrCreateForSite(['C++', 'C#'], 'page', 'en', $site->id);
    $tags = Tag::query()->orderBy('id')->get();

    expect($tags->map(static fn (Tag $tag): array => $tag->getTranslations('name'))->all())->toBe([['en' => 'C++'], ['en' => 'C#']])
        ->and($tags->map(static fn (Tag $tag): array => $tag->getTranslations('slug'))->unique())->toHaveCount(2);
});

function taggablePageFixture(Page $page): TaggablePage
{
    $taggablePage = new TaggablePage;
    $taggablePage->setRawAttributes([
        ...$page->getAttributes(),
        'created_by' => $page->getAttribute('created_by'),
        'deleted_by' => $page->getAttribute('deleted_by'),
        'updated_by' => $page->getAttribute('updated_by'),
    ], sync: true);
    $taggablePage->exists = true;
    $taggablePage->setConnection($page->getConnectionName());

    return $taggablePage;
}
