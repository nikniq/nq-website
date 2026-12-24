<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Game extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'description', 'url', 'thumbnail', 'screenshots', 'genre', 'tags',
        'client_id', 'client_secret', 'redirect_uris',
        'is_public', 'is_enabled', 'is_featured', 'is_dementia', 'sort_order', 'notes',
    ];

    protected $hidden = ['client_secret'];

    protected $casts = [
        'tags' => 'array',
        'redirect_uris' => 'array',
            'screenshots' => 'array',
        'is_public' => 'boolean',
        'is_enabled' => 'boolean',
        'is_featured' => 'boolean',
        'is_dementia' => 'boolean',
    ];

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('sitemap.xml');
        static::saved($forget);
        static::deleted($forget);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function favouritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favourites')->withTimestamps();
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(PlayerToken::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GameEvent::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(PlayerGameStat::class);
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%")
                ->orWhere('genre', 'like', "%{$term}%");
        });
    }

    /**
     * Catalogue filters shared by the web and API listings.
     *
     * @param  array{genre?:string|null, featured?:bool, dementia?:bool, sort?:string|null}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (! empty($filters['genre'])) {
            $query->where('genre', $filters['genre']);
        }
        if (! empty($filters['featured'])) {
            $query->where('is_featured', true);
        }
        if (! empty($filters['dementia'])) {
            $query->where('is_dementia', true);
        }

        return match ($filters['sort'] ?? null) {
            'name' => $query->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderBy('name'),
            'popular' => $query->orderByDesc('favourited_by_count')->orderBy('name'),
            default => $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name'),
        };
    }

    /** Other enabled games a player of this one might like: same genre first, then featured. */
    public function related(int $limit = 4): Collection
    {
        return static::enabled()->whereKeyNot($this->id)->withCount('favouritedBy')
            ->orderByRaw('case when genre = ? then 0 else 1 end', [$this->genre ?? ''])
            ->orderByDesc('is_featured')->orderByDesc('favourited_by_count')->orderBy('sort_order')
            ->limit($limit)->get();
    }

    /** Distinct genres of enabled games, for the filter chips. */
    public static function genres(): array
    {
        return static::enabled()->whereNotNull('genre')->distinct()->orderBy('genre')->pluck('genre')->all();
    }

    public static function generateClientId(): string
    {
        return Str::lower(Str::random(32));
    }

    public static function generateSecret(): string
    {
        return Str::random(48);
    }

    public function setPlainSecret(string $plain): void
    {
        $this->client_secret = Hash::make($plain);
    }

    public function verifySecret(?string $plain): bool
    {
        return is_string($plain) && $plain !== '' && $this->client_secret !== null
            && Hash::check($plain, $this->client_secret);
    }

    public function redirectAllowed(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris ?? [], true);
    }

    /** A .webp next to a local .jpg/.png thumbnail, when one exists (smaller, same picture). */
    public function webpUrl(): ?string
    {
        $url = $this->thumbnailUrl();
        if (! $url || ! str_starts_with($url, '/') || ! preg_match('/\.(jpe?g|png)$/i', $url)) {
            return null;
        }
        $webp = preg_replace('/\.(jpe?g|png)$/i', '.webp', $url);

        return file_exists(public_path(ltrim($webp, '/'))) ? $webp : null;
    }

    /**
     * Screenshot URLs: the admin list, then any images dropped into
     * public_html/images/games/{slug}/ (sorted by file name), without duplicates.
     *
     * @return array<int, string>
     */
    public function screenshotUrls(): array
    {
        $norm = fn (string $u) => Str::startsWith($u, ['http://', 'https://', '/']) ? $u : '/'.ltrim($u, '/');
        $urls = array_map($norm, array_values(array_filter($this->screenshots ?? [], 'is_string')));
        if ($this->slug && is_dir($dir = public_path('images/games/'.$this->slug))) {
            $files = glob($dir.'/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [];
            sort($files, SORT_NATURAL);
            $byBase = [];
            foreach ($files as $f) {
                // Prefer the .webp when both shot.png and shot.webp exist.
                $base = pathinfo($f, PATHINFO_FILENAME);
                if (! isset($byBase[$base]) || str_ends_with($f, '.webp')) {
                    $byBase[$base] = '/images/games/'.$this->slug.'/'.basename($f);
                }
            }
            $urls = array_merge($urls, array_values($byBase));
        }

        return array_values(array_unique($urls));
    }

    /** Thumbnail first, then screenshots: the pictures a gallery shows. */
    public function galleryUrls(): array
    {
        return array_values(array_unique(array_filter(array_merge([$this->webpUrl() ?? $this->thumbnailUrl()], $this->screenshotUrls()))));
    }

    /**
     * A local image URL with ?v=<modified time>, so a replaced picture reaches
     * returning visitors despite the year-long browser cache. Remote URLs and
     * missing files are returned unchanged.
     */
    public static function versioned(?string $url): ?string
    {
        if (! $url || ! str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, '?')) {
            return $url;
        }
        $mtime = @filemtime(public_path(ltrim($url, '/')));

        return $mtime ? $url.'?v='.$mtime : $url;
    }

    /**
     * Added in the last 30 days, and not part of the first catalogue import
     * (on a fresh install every game is created at once and none is "new").
     */
    public function isNew(): bool
    {
        if (! $this->created_at || $this->created_at->lt(now()->subDays(30))) {
            return false;
        }
        // Looked up once per request (the container is fresh for each request and test).
        if (! app()->bound('games.first_created_at')) {
            app()->instance('games.first_created_at', static::min('created_at') ?? '');
        }
        $firstAt = app('games.first_created_at');

        return $firstAt !== '' && $this->created_at->gt(\Illuminate\Support\Carbon::parse($firstAt)->addDay());
    }

    public function thumbnailUrl(): ?string
    {
        if (! $this->thumbnail) {
            return null;
        }

        return Str::startsWith($this->thumbnail, ['http://', 'https://', '/'])
            ? $this->thumbnail
            : '/'.ltrim($this->thumbnail, '/');
    }

    /**
     * Description in the current language: lang/{locale}/games.php keyed by slug,
     * used only while the stored text is still the seeded English (an admin
     * edit wins until the translation is updated).
     */
    public function localDescription(): ?string
    {
        $key = "games.{$this->slug}";
        $seeded = \Database\Seeders\GamesSeeder::GAMES[$this->slug][3] ?? null;

        if (! app()->isLocale('en') && \Illuminate\Support\Facades\Lang::hasForLocale($key) && $this->description === $seeded) {
            return __($key);
        }

        return $this->description;
    }

    /** Genre name in the current language (lang/{locale}/genres.php), or as stored. */
    public static function genreLabel(?string $genre): ?string
    {
        return $genre && \Illuminate\Support\Facades\Lang::hasForLocale("genres.{$genre}") ? __("genres.{$genre}") : $genre;
    }
}
