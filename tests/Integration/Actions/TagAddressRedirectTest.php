<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Tags\Actions\ResolveTagBySlugAction;
use Capell\Tags\Enums\TagTypeEnum;
use Capell\Tags\Models\Tag;

function addressedTag(Site $site, string $slug, bool $status = true): Tag
{
    return Tag::factory()->site($site)->type(TagTypeEnum::Page)->create([
        'name' => ['en' => $slug . '-en', 'de' => $slug . '-de'],
        'slug' => ['en' => $slug . '-en', 'de' => $slug . '-de'],
        'status' => $status,
    ]);
}

function readdressTag(Tag $tag, string $slug): void
{
    $tag->refresh()->update(['slug' => ['en' => $slug . '-en', 'de' => $slug . '-de']]);
}

/** @return array{int, string}|null the tag an address leads to and its present address */
function tagAt(Site $site, string $slug, string $locale): ?array
{
    $resolution = ResolveTagBySlugAction::run($slug, $site->id, $locale, TagTypeEnum::Page->value);

    return $resolution === null ? null : [$resolution->tag->id, $resolution->canonicalSlug];
}

beforeEach(function (): void {
    $this->site = Site::factory()->create();
});

it('leads every address a tag ever had to the present one, in each language', function (): void {
    $tag = addressedTag($this->site, 'first');
    readdressTag($tag, 'second');
    readdressTag($tag, 'third');

    foreach (['en', 'de'] as $locale) {
        foreach (['first', 'second', 'third'] as $slug) {
            expect(tagAt($this->site, $slug . '-' . $locale, $locale))->toBe([$tag->id, 'third-' . $locale]);
        }
    }

    // An address is one in its own language only.
    expect(tagAt($this->site, 'first-de', 'en'))->toBeNull();
});

it('makes no circle when an address is changed back', function (): void {
    $tag = addressedTag($this->site, 'first');
    readdressTag($tag, 'second');
    readdressTag($tag, 'first');

    expect($tag->refresh()->merged_slug_aliases)->toEqual(['de' => ['second-de'], 'en' => ['second-en']]);
});

it('gives an old address to whatever uses it now', function (): void {
    $older = addressedTag($this->site, 'first');
    readdressTag($older, 'second');
    $newer = addressedTag($this->site, 'first');

    expect(tagAt($this->site, 'first-en', 'en'))->toBe([$newer->id, 'first-en']);

    readdressTag($newer, 'third');

    expect(tagAt($this->site, 'first-en', 'en'))->toBe([$newer->id, 'third-en']);
});

it('leaves another site its old addresses', function (): void {
    $other = Site::factory()->create();
    $tag = addressedTag($this->site, 'first');
    readdressTag($tag, 'second');
    addressedTag($other, 'first');

    expect(tagAt($this->site, 'first-en', 'en'))->toBe([$tag->id, 'second-en']);
});

it('answers at no address of a tag that is switched off', function (): void {
    $tag = addressedTag($this->site, 'first', status: false);
    readdressTag($tag, 'second');

    expect(tagAt($this->site, 'first-en', 'en'))->toBeNull()
        ->and(tagAt($this->site, 'second-en', 'en'))->toBeNull();
});
