<?php

namespace App\Support;

/**
 * The thinking skills each game exercises (weights 1–3). Feeds the player's
 * skills profile and recommendations in ProgressService. This is a playful
 * guide to what a player practises, not a cognitive or medical assessment.
 * A test requires an entry for every game in GamesSeeder::GAMES.
 */
class Skills
{
    public const ALL = [
        'memory' => ['🧠', 'Memory'],
        'logic' => ['🧩', 'Logic'],
        'strategy' => ['♟️', 'Strategy'],
        'reflexes' => ['⚡', 'Reflexes'],
        'spatial' => ['🧭', 'Spatial sense'],
        'focus' => ['🎯', 'Focus'],
    ];

    public const GAMES = [
        'chopper' => ['reflexes' => 3, 'spatial' => 2, 'focus' => 2],
        'blockworld' => ['spatial' => 3, 'strategy' => 2, 'memory' => 1],
        'towers' => ['strategy' => 3, 'logic' => 2, 'focus' => 1],
        'dungeon' => ['strategy' => 2, 'memory' => 2, 'spatial' => 2],
        'space-invaders' => ['reflexes' => 3, 'focus' => 2],
        'missile-command' => ['reflexes' => 3, 'focus' => 2, 'strategy' => 1],
        'asteroids' => ['reflexes' => 3, 'spatial' => 2],
        'pacman' => ['reflexes' => 2, 'spatial' => 2, 'strategy' => 1],
        'tetris' => ['spatial' => 3, 'reflexes' => 2, 'focus' => 1],
        'snake' => ['reflexes' => 2, 'spatial' => 2, 'focus' => 2],
        'pong' => ['reflexes' => 3, 'focus' => 1],
        'frogger' => ['reflexes' => 2, 'focus' => 2, 'spatial' => 1],
        'bomberman' => ['strategy' => 2, 'reflexes' => 2, 'spatial' => 1],
        'mindsweeper' => ['logic' => 3, 'focus' => 2],
        'reversi' => ['strategy' => 3, 'logic' => 2],
        'chess' => ['strategy' => 3, 'logic' => 3, 'memory' => 1],
        'candy' => ['spatial' => 2, 'focus' => 2, 'logic' => 1],
        'space-huggers' => ['reflexes' => 3, 'spatial' => 1],
        'miniciv' => ['strategy' => 3, 'logic' => 1],
        'dwarfs' => ['strategy' => 2, 'spatial' => 2],
        'woolfie' => ['strategy' => 2, 'spatial' => 2, 'focus' => 2, 'memory' => 1],
        'lawyer-memory' => ['memory' => 3, 'focus' => 2],
        'doctor-memory' => ['memory' => 3, 'focus' => 2],
        'note-quest' => ['memory' => 2, 'focus' => 2, 'logic' => 1],
        'mahjong' => ['spatial' => 2, 'focus' => 2, 'memory' => 2],
        'starlasso' => ['reflexes' => 2, 'spatial' => 2, 'focus' => 1],
        'starsling' => ['reflexes' => 3, 'focus' => 2],
        'league' => ['strategy' => 3, 'reflexes' => 2],
        'chinese-chess' => ['strategy' => 3, 'logic' => 3, 'memory' => 1],
        'baccarat' => ['logic' => 1, 'focus' => 1],
        'poker' => ['logic' => 2, 'strategy' => 2, 'memory' => 1],
        'risk' => ['strategy' => 3, 'logic' => 2, 'focus' => 1],
        'sudoku' => ['logic' => 3, 'focus' => 2, 'memory' => 1],
    ];

    /** @return array<string,int> */
    public static function for(?string $slug): array
    {
        return self::GAMES[$slug] ?? [];
    }

    public static function label(?string $skill): string
    {
        if ($skill === null) {
            return '';
        }

        return __(self::ALL[$skill][1] ?? ucfirst($skill));
    }

    public static function icon(?string $skill): string
    {
        return self::ALL[$skill][0] ?? '•';
    }

    /** "Memory and focus" style summary of a game's top skills. */
    public static function summary(?string $slug, int $n = 2): string
    {
        $top = collect(self::for($slug))->sortDesc()->keys()->take($n)->map(fn ($s) => self::label($s));

        return $top->count() > 1 ? __(':a and :b', ['a' => $top[0], 'b' => mb_strtolower($top[1])]) : (string) $top->first();
    }
}
