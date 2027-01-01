<?php

declare(strict_types=1);

namespace Capell\Tags\Models;

use ArrayAccess;
use Capell\Core\Data\Database\SqlFragment;
use Capell\Core\Models\Concerns\HasStatus;
use Capell\Core\Models\Contracts\Statusable;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Tags\Database\Factories\TagFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Override;
use Traversable;

/**
 * @property int $id
 * @property array<string, string> $name
 * @property array<string, string> $slug
 * @property array<string, list<string>>|null $merged_slug_aliases
 * @property string|null $type
 * @property int|null $order_column
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property bool $featured
 * @property bool $status
 * @property int|null $site_id
 * @property int $workspace_id
 * @property-read SupportCollection<int, Page> $pages
 * @property-read SupportCollection<int, Taggable> $taggables
 * @property-read int|null $pages_count
 * @property-read int|null $taggables_count
 * @property-read Site|null $site
 * @property-read mixed $translations
 *
 * @method static Builder<static>|Tag containing(string $name, $locale = null)
 * @method static Builder<static>|Tag disabled()
 * @method static Builder<static>|Tag enabled()
 * @method static TagFactory factory($count = null, $state = [])
 * @method static Builder<static>|Tag ordered(string $direction = 'asc', $locale = null)
 * @method static Builder<static>|Tag whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|Tag whereJsonContainsLocales(string $column, array<int, string> $locales, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|Tag whereLocale(string $column, string $locale)
 * @method static Builder<static>|Tag whereLocales(string $column, array<int, string> $locales)
 * @method static Builder<static>|Tag withTranslatedLocales(string $key)
 * @method static Builder<static>|Tag withType(?string $type = null)
 * @method static Builder<static>|Tag status(bool $enabled)
 *
 * @mixin Model
 */
class Tag extends \Spatie\Tags\Tag implements Statusable
{
    /** @use HasStatus<self> */
    use HasStatus;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'featured',
        'meta',
        'merged_slug_aliases',
        'name',
        'order_column',
        'site_id',
        'slug',
        'status',
        'type',
        'workspace_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'featured' => 'bool',
        'status' => 'bool',
        'workspace_id' => 'int',
    ];

    protected static string $factory = TagFactory::class;

    /**
     * @param  string|array<array-key, string|self>|ArrayAccess<array-key, string|self>  $values
     * @return SupportCollection<int, self>|self
     */
    #[Override]
    public static function findOrCreate(string|array|ArrayAccess $values, ?string $type = null, ?string $locale = null): SupportCollection|self
    {
        if (is_string($values)) {
            return static::findOrCreateFromString($values, $type, $locale);
        }

        $normalisedValues = match (true) {
            is_array($values) => $values,
            $values instanceof Traversable => iterator_to_array($values),
            default => [],
        };

        $tags = SupportCollection::make($normalisedValues)
            ->map(function (string|self $value) use ($type, $locale): self {
                if ($value instanceof self) {
                    return $value;
                }

                return static::findOrCreateFromString($value, $type, $locale);
            });

        return $tags->values();
    }

    /**
     * @param  string|array<array-key, string|self>|ArrayAccess<array-key, string|self>  $values
     * @return SupportCollection<int, self>|self
     */
    public static function findOrCreateForSite(string|array|ArrayAccess $values, ?string $type = null, ?string $locale = null, ?int $siteId = null): SupportCollection|self
    {
        if ($siteId === null) {
            return static::findOrCreate($values, $type, $locale);
        }

        if (is_string($values)) {
            return static::findOrCreateFromStringForSite($values, $type, $locale, $siteId);
        }

        $normalisedValues = match (true) {
            is_array($values) => $values,
            $values instanceof Traversable => iterator_to_array($values),
            default => [],
        };

        return SupportCollection::make($normalisedValues)
            ->map(function (string|self $value) use ($type, $locale, $siteId): self {
                if ($value instanceof self) {
                    return $value;
                }

                return static::findOrCreateFromStringForSite($value, $type, $locale, $siteId);
            })
            ->values();
    }

    #[Override]
    public static function findOrCreateFromString(string $name, ?string $type = null, ?string $locale = null): self
    {
        $locale ??= static::getLocale();

        $tag = static::findFromString($name, $type, $locale);

        if (! $tag) {
            $defaultLocale = static::getLocale();

            if ($locale !== $defaultLocale) {
                $tag = static::findFromString($name, $type, $defaultLocale);
            }

            $tag ??= self::findIgnoringCase($name, $type, $locale, null);

            if (! $tag) {
                $tag = static::query()->create([
                    'name' => [$locale => $name],
                    'slug' => [$locale => self::freeSlug($name, $type, $locale, null)],
                    'type' => $type,
                ]);
            } elseif (! $tag->hasTranslation('name', $locale)) {
                $tag->setTranslation('name', $locale, $name);
                $tag->setTranslation('slug', $locale, self::freeSlug($name, $type, $locale, $tag->site_id));
                $tag->save();
            }
        }

        return $tag;
    }

    public static function findOrCreateFromStringForSite(string $name, ?string $type = null, ?string $locale = null, int $siteId = 0): self
    {
        $locale ??= static::getLocale();

        $tag = self::findFromStringForSite($name, $type, $locale, $siteId)
            ?? self::findFromStringForSite($name, $type, $locale, null);

        if (! $tag instanceof Tag) {
            $defaultLocale = static::getLocale();

            if ($locale !== $defaultLocale) {
                $tag = self::findFromStringForSite($name, $type, $defaultLocale, $siteId)
                    ?? self::findFromStringForSite($name, $type, $defaultLocale, null);
            }

            $tag ??= self::findIgnoringCase($name, $type, $locale, $siteId)
                ?? self::findIgnoringCase($name, $type, $locale, null);

            if (! $tag instanceof Tag) {
                $tag = static::query()->create([
                    'name' => [$locale => $name],
                    'slug' => [$locale => self::freeSlug($name, $type, $locale, $siteId)],
                    'site_id' => $siteId,
                    'type' => $type,
                ]);
            } elseif (! $tag->hasTranslation('name', $locale)) {
                $tag->setTranslation('name', $locale, $name);
                $tag->setTranslation('slug', $locale, self::freeSlug($name, $type, $locale, $tag->site_id));
                $tag->save();
            }
        }

        return $tag;
    }

    /** @return array<int, string> */
    #[Override]
    public function getTranslatedLocales(string $key): array
    {
        return Language::getLanguageLocales();
    }

    public function getUrl(Page $tagPage, Language $language): string
    {
        $slug = (string) ($this->getTranslations('slug')[$language->code] ?? '');
        $pageUrl = $tagPage->relationLoaded('pageUrl') ? $tagPage->pageUrl : null;

        if ($pageUrl === null) {
            return '/' . $slug;
        }

        if (str_contains($pageUrl->full_url, '*')) {
            return str_replace('*', $slug, $pageUrl->full_url);
        }

        return $pageUrl->full_url . '/' . $slug;
    }

    /**
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * @return MorphToMany<Page, $this>
     */
    public function pages(): MorphToMany
    {
        return $this->morphedByMany(Page::class, 'taggable');
    }

    /**
     * Access the raw taggable pivot records for this tag.
     *
     * This returns the pivot rows from the `taggables` table so callers can
     * inspect which models (type + id) are associated with this tag. For
     * convenience use the morph-specific relations like `pages()` when you
     * need the hydrated models. Consumer packages (blog, layout-builder) register
     * their own morph relations via Tag::resolveRelationUsing().
     */
    /** @return HasMany<Taggable, $this> */
    public function taggables(): HasMany
    {
        return $this->hasMany(Taggable::class, 'tag_id', 'id');
    }

    #[Override]
    public function scopeOrdered(Builder $query, string $direction = 'asc', ?string $locale = null): Builder
    {
        $direction = strtolower($direction);
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Tag sort direction must be asc or desc.');
        }

        $locale ??= static::getLocale();

        $query->orderBy($this->determineOrderColumnName(), $direction);

        $translatedNameExpression = SqlFragment::raw(
            $this->getQuery()->getGrammar()->wrap('name->' . $locale),
        );
        $query->orderBy($translatedNameExpression->expression(), $direction);

        return $query;
    }

    #[Override]
    public function shouldSortWhenCreating(): bool
    {
        return false;
    }

    public function getFirstTranslationLocale(string $key): ?string
    {
        $locales = $this->getTranslatedLocales($key);

        foreach ($locales as $locale) {
            if ($this->hasTranslation($key, $locale)) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * @param  string  $key
     */
    #[Override]
    public function getAttributeValue($key): mixed
    {
        if (! $this->isTranslatableAttribute($key)) {
            return parent::getAttributeValue($key);
        }

        $value = $this->getTranslation($key, $this->getLocale(), $this->useFallbackLocale());

        if (blank($value)) {
            $locale = $this->getFirstTranslationLocale($key);

            if (! in_array($locale, [null, '', '0'], true)) {
                $value = $this->getTranslation($key, $locale, false);
            }
        }

        return $value;
    }

    /**
     * A copy is a tag of its own: it gets a free address in each of its languages, made from the names it has now, and leaves the older addresses to the first tag.
     *
     * @param  array<array-key, mixed>|null  $except
     */
    #[Override]
    public function replicate(?array $except = null): static
    {
        $copy = parent::replicate([...($except ?? []), 'merged_slug_aliases']);

        foreach ($copy->getTranslations('name') as $locale => $name) {
            if (is_string($name)) {
                $copy->setTranslation('slug', (string) $locale, self::freeSlug($name, $copy->type, (string) $locale, $copy->site_id));
            }
        }

        return $copy;
    }

    #[Override]
    protected static function booted(): void
    {
        static::saving(function (self $tag): void {
            $tag->assertScopedSlugIsUnique();
            $tag->keepOldAddresses();
        });

        static::saved(function (self $tag): void {
            if ($tag->wasRecentlyCreated || $tag->wasChanged('slug')) {
                $tag->takeAddressesFromOtherTags();
            }
        });
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function scopeWithTranslatedLocales(Builder $query, string $key): Builder
    {
        return $query->addSelect($this->qualifyColumn('*'));
    }

    /**
     * @return list<string>
     */
    protected function getTranslatedLocalesAttribute(): array
    {
        return array_keys($this->getTranslations('name'));
    }

    /**
     * The tag library makes the slug from the name again on every save. A slug is the tag's public address, so the one
     * an owner typed, and the one links already use when a tag is renamed, stays. Only a missing slug is made here.
     */
    #[Override]
    protected function generateSlug(string $locale): string
    {
        $slug = $this->getTranslation('slug', $locale, false);

        return is_string($slug) && trim($slug) !== '' ? trim($slug) : parent::generateSlug($locale);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'meta' => 'json',
            'merged_slug_aliases' => 'array',
            'featured' => 'boolean',
            'status' => 'boolean',
        ];
    }

    private static function findFromStringForSite(string $name, ?string $type, string $locale, ?int $siteId): ?self
    {
        $tag = static::query()
            ->where('type', $type)
            ->where('site_id', $siteId)
            ->where(function (Builder $query) use ($name, $locale): void {
                $query->where('name->' . $locale, $name)
                    ->orWhere('slug->' . $locale, $name);
            })
            ->first();

        return $tag instanceof self ? $tag : null;
    }

    /**
     * "NEWS" and "News" are one tag to the person typing them. They make the same slug, so without this the second
     * spelling was refused with an error that no field on an article or page shows.
     */
    private static function findIgnoringCase(string $name, ?string $type, string $locale, ?int $siteId): ?self
    {
        $wanted = mb_strtolower(trim($name));

        $tag = static::query()
            ->where('type', $type)
            ->where('site_id', $siteId)
            ->where(function (Builder $query) use ($name, $locale): void {
                $query->where('slug->' . $locale, str($name)->slug()->toString())
                    ->orWhere(static fn (Builder $query): Builder => $query->containing(trim($name), $locale));
            })
            ->get()
            ->first(static function (self $tag) use ($locale, $wanted): bool {
                $otherName = $tag->getTranslation('name', $locale, false);

                return is_string($otherName) && mb_strtolower(trim($otherName)) === $wanted;
            });

        return $tag instanceof self ? $tag : null;
    }

    /** "C++" and "C#" both shorten to "c": the second of two different names gets a number instead of a refusal. */
    private static function freeSlug(string $name, ?string $type, string $locale, ?int $siteId): string
    {
        $base = str($name)->slug()->toString();
        $slug = $base;
        $number = 2;

        while ($slug !== '' && static::query()->where('type', $type)->where('site_id', $siteId)->where('slug->' . $locale, $slug)->exists()) {
            $slug = $base . '-' . $number;
            $number++;
        }

        return $slug;
    }

    /** The address a tag had goes on leading to it, the same way as the address of a tag merged into it. */
    private function keepOldAddresses(): void
    {
        if (! $this->exists || ! $this->isDirty('slug')) {
            return;
        }

        $stored = $this->getRawOriginal('slug');
        $before = is_string($stored) ? json_decode($stored, true) : null;
        $current = $this->getTranslations('slug');
        $aliases = (array) $this->merged_slug_aliases;

        foreach (is_array($before) ? $before : [] as $locale => $slug) {
            if (is_string($slug) && $slug !== '' && $slug !== ($current[$locale] ?? null)) {
                $aliases[$locale] = [...($aliases[$locale] ?? []), $slug];
            }
        }

        foreach ($aliases as $locale => $slugs) {
            $aliases[$locale] = array_values(array_diff(array_unique($slugs), [$current[$locale] ?? null]));
        }

        $this->merged_slug_aliases = array_filter($aliases) ?: null;
    }

    /** An address that a tag takes is its own from then on, and stops leading to the tag that had it before. */
    private function takeAddressesFromOtherTags(): void
    {
        foreach ($this->getTranslations('slug') as $locale => $slug) {
            self::query()
                ->where('type', $this->type)
                ->where('site_id', $this->site_id)
                ->whereKeyNot($this->getKey())
                ->whereJsonContains('merged_slug_aliases->' . $locale, $slug)
                ->get()
                ->each(function (self $other) use ($locale, $slug): void {
                    $aliases = (array) $other->merged_slug_aliases;
                    $aliases[$locale] = array_values(array_diff($aliases[$locale] ?? [], [$slug]));
                    $other->merged_slug_aliases = array_filter($aliases) ?: null;
                    $other->save();
                });
        }
    }

    private function assertScopedSlugIsUnique(): void
    {
        $slugTranslations = $this->getTranslations('slug');
        $locales = array_keys($slugTranslations);

        foreach ($locales as $locale) {
            $slug = $slugTranslations[$locale] ?? null;

            if (! is_string($slug) || trim($slug) === '') {
                continue;
            }

            $duplicateExists = self::query()
                ->where('type', $this->type)
                ->where('site_id', $this->site_id)
                ->when($this->exists && $this->getKey() !== null, fn (Builder $query): Builder => $query->whereKeyNot($this->getKey()))
                ->where('slug->' . $locale, trim($slug))
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'slug' => __('capell-tags::form.slug_unique'),
                ]);
            }
        }
    }
}
