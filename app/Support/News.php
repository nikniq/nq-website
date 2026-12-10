<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * News articles live in the repo: metadata here, body in
 * resources/views/news/articles/{slug}.blade.php. Newest first.
 */
class News
{
    public const ARTICLES = [
        ['your-progress-and-a-game-every-day', 'Your progress, and a game for every day', '2026-12-11', 'A daily game pick, streaks and a skills profile on your dashboard, plus passkey sign-in and a theme that follows your device.', '/images/games/mahjong.jpg'],
        ['a-fresh-look-and-a-toolkit-for-game-makers', 'A fresh look', '2026-11-05', 'The portal has a calmer, friendlier design.', '/images/games/space-invaders.jpg'],
        ['calm-mode-and-dementia-friendly-games', 'Calm mode and dementia-friendly games', '2026-10-25', 'A new filter finds games with a gentle pace and simple rules, and calm mode turns down motion and colour across the site.', '/images/games/reversi.jpg'],
        ['one-account-for-every-game', 'One account for every NikniQ game', '2026-10-21', 'The new nikniq.com portal brings every game together, with favourites, saved scores and leaderboards under a single sign-in.', '/images/games/pacman.jpg'],
    ];

    /** @return Collection<int, object{slug:string,title:string,date:Carbon,summary:string,image:string}> */
    public static function all(): Collection
    {
        // Translated title/summary live in lang/{locale}/news.php keyed by slug.
        $tr = fn ($slug, $field, $english) => ! app()->isLocale('en') && \Illuminate\Support\Facades\Lang::hasForLocale("news.{$slug}.{$field}") ? __("news.{$slug}.{$field}") : $english;

        return collect(self::ARTICLES)->map(fn ($a) => (object) [
            'slug' => $a[0], 'title' => $tr($a[0], 'title', $a[1]), 'date' => Carbon::parse($a[2]), 'summary' => $tr($a[0], 'summary', $a[3]), 'image' => $a[4],
        ]);
    }

    public static function find(string $slug): ?object
    {
        return self::all()->firstWhere('slug', $slug);
    }
}
