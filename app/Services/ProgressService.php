<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\PlayerGameStat;
use App\Models\User;
use App\Support\Skills;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Player progress (streaks, active days, games explored, milestones) and the
 * daily game pick. Read-only: everything is derived from game_events and
 * player_game_stats, which GameStatsService writes.
 */
class ProgressService
{
    public function __construct(private GameStatsService $stats) {}

    /** @var array<int, array> */
    private array $profiles = [];

    /**
     * Skills profile, 0–100 per skill. Each played game adds its skill weights,
     * scaled by how much it was played (diminishing after ~20 plays) and how well
     * (leaderboard percentile, else win rate). A guide to practice, not a test.
     *
     * @return array{skills: array<string, array{score:int, games:int}>, plays:int, ready:bool, strongest:?string, weakest:?string}
     */
    public function skillProfile(User $user): array
    {
        if (isset($this->profiles[$user->id])) {
            return $this->profiles[$user->id];
        }
        $rows = PlayerGameStat::with('game:id,slug')->where('user_id', $user->id)->get()->filter(fn ($s) => $s->game);
        $ranks = $rows->isEmpty() ? [] : $this->stats->ranksFor($user);
        $counts = $rows->isEmpty() ? collect() : DB::table('player_game_stats')->whereIn('game_id', $rows->pluck('game_id'))->selectRaw('game_id, count(*) as n')->groupBy('game_id')->pluck('n', 'game_id');

        $raw = array_fill_keys(array_keys(Skills::ALL), 0.0);
        $games = array_fill_keys(array_keys(Skills::ALL), 0);
        $plays = 0;
        foreach ($rows as $s) {
            $p = max((int) $s->plays, 1);
            $plays += (int) $s->plays;
            $engagement = min(1, log(1 + $p) / log(21));
            $rank = $ranks[$s->game_id] ?? null;
            $n = (int) ($counts[$s->game_id] ?? 1);
            $perf = $rank && $n > 1 ? 1 - ($rank - 1) / ($n - 1) : ($s->plays ? min(1, $s->wins / $s->plays + .3) : .5);
            foreach (Skills::for($s->game->slug) as $skill => $w) {
                $raw[$skill] += $w * $engagement * (.5 + .5 * $perf);
                $games[$skill]++;
            }
        }
        $skills = collect($raw)->map(fn ($r, $k) => ['score' => (int) round(100 * (1 - exp(-$r / 5))), 'games' => $games[$k]])->all();
        $sorted = collect($skills)->sortBy('score');

        return $this->profiles[$user->id] = [
            'skills' => $skills,
            'plays' => $plays,
            // Needs real plays in at least two games with mapped skills, or strongest/weakest mean nothing.
            'ready' => $plays > 0 && $rows->count() >= 2 && $sorted->max('score') > 0,
            'strongest' => $plays && $sorted->max('score') > 0 ? $sorted->keys()->last() : null,
            'weakest' => $sorted->keys()->first(),
        ];
    }

    /**
     * Games that round out the profile: weighted towards the skills the player has
     * practised least, untried games first, skipping anything played in the last day.
     *
     * @return Collection<int, array{game:Game, reason:string, skills:string}>
     */
    public function recommendations(User $user, int $limit = 4): Collection
    {
        $profile = $this->skillProfile($user);
        $recent = GameEvent::where('user_id', $user->id)->where('occurred_at', '>=', now()->subDay())->distinct()->pluck('game_id')->flip();
        $tried = PlayerGameStat::where('user_id', $user->id)->pluck('game_id')->flip();

        $ranked = Game::enabled()->whereNotNull('url')->get()
            ->reject(fn ($g) => isset($recent[$g->id]))
            ->map(function (Game $g) use ($profile, $tried) {
                $need = 0.0;
                $best = null;
                foreach (Skills::for($g->slug) as $skill => $w) {
                    $gap = (100 - $profile['skills'][$skill]['score']) / 100;
                    $need += $w * $gap;
                    if (! $best || $w * $gap > $best[1]) {
                        $best = [$skill, $w * $gap];
                    }
                }
                $score = $need + (isset($tried[$g->id]) ? 0 : 1.5) + ($g->is_featured ? .3 : 0) + (crc32(now()->toDateString().$g->id) % 100) / 400;
                $reason = $best ? __('Builds your :skill', ['skill' => mb_strtolower(Skills::label($best[0]))]) : __('Something different');

                return ['game' => $g, 'score' => $score, 'reason' => $reason, 'skills' => Skills::summary($g->slug), 'top' => $best[0] ?? null];
            })
            ->sortByDesc('score')->values();

        if ($profile['ready']) {
            return $ranked->take($limit)->map(fn ($r) => array_diff_key($r, ['top' => 1]))->values();
        }

        // New players: a spread of different skills to try, not four games that all train the same thing.
        $picked = collect();
        $seen = [];
        foreach ($ranked as $r) {
            $top = array_key_first(collect(Skills::for($r['game']->slug))->sortDesc()->all());
            if ($top && ! isset($seen[$top])) {
                $seen[$top] = true;
                $r['reason'] = __('Try it for :skill', ['skill' => mb_strtolower(Skills::label($top))]);
                $picked->push($r);
            }
            if ($picked->count() >= $limit) {
                break;
            }
        }
        foreach ($ranked as $r) {
            if ($picked->count() >= $limit) {
                break;
            }
            if (! $picked->contains(fn ($p) => $p['game']->is($r['game']))) {
                $picked->push($r);
            }
        }

        return $picked->map(fn ($r) => array_diff_key($r, ['top' => 1]))->values();
    }

    /** Every distinct day (Y-m-d, app timezone) the player did anything in a game, newest first. */
    public function activeDays(User $user, int $limitDays = 400): Collection
    {
        return GameEvent::where('user_id', $user->id)
            ->where('occurred_at', '>=', now()->subDays($limitDays)->startOfDay())
            ->pluck('occurred_at')
            ->map(fn ($t) => Carbon::parse($t)->toDateString())
            ->unique()->sortDesc()->values();
    }

    /** @return array{current:int, best:int, today:bool} Consecutive days played; today still counts as "alive" until midnight. */
    public function streak(User $user, ?Collection $days = null): array
    {
        $days = ($days ?? $this->activeDays($user))->flip();
        $today = now()->toDateString();
        $cursor = isset($days[$today]) ? now() : now()->subDay();
        $current = 0;
        while (isset($days[$cursor->toDateString()])) {
            $current++;
            $cursor = $cursor->copy()->subDay();
        }

        $best = 0;
        $run = 0;
        $prev = null;
        foreach ($days->keys()->sort()->values() as $d) {
            $run = ($prev && Carbon::parse($prev)->addDay()->toDateString() === $d) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $d;
        }

        return ['current' => $current, 'best' => max($best, $current), 'today' => isset($days[$today])];
    }

    /** Last $n days, oldest first: date + whether the player was active. */
    public function calendar(User $user, int $n = 28, ?Collection $days = null): Collection
    {
        $set = ($days ?? $this->activeDays($user))->flip();

        return collect(range($n - 1, 0))->map(function ($i) use ($set) {
            $d = now()->subDays($i)->startOfDay();

            return (object) ['date' => $d, 'active' => isset($set[$d->toDateString()])];
        });
    }

    /** Full progress bundle for the dashboard. */
    public function for(User $user): array
    {
        $days = $this->activeDays($user);
        $total = Game::enabled()->count();
        $played = GameEvent::where('user_id', $user->id)->whereIn('game_id', Game::enabled()->select('id'))->distinct()->count('game_id');
        $streak = $this->streak($user, $days);

        $milestones = collect([
            ['🎮', __('First game'), $played >= 1],
            ['🧭', __('Explorer: 5 games'), $played >= 5],
            ['🗺️', __('Globetrotter: 15 games'), $played >= 15],
            ['🔥', __('3-day streak'), $streak['best'] >= 3],
            ['⚡', __('7-day streak'), $streak['best'] >= 7],
            ['📅', __('30 days played'), $days->count() >= 30],
        ])->map(fn ($m) => (object) ['icon' => $m[0], 'label' => $m[1], 'done' => $m[2]]);

        return [
            'streak' => $streak,
            'daysPlayed' => $days->count(),
            'calendar' => $this->calendar($user, 28, $days),
            'explored' => $played,
            'totalGames' => $total,
            'milestones' => $milestones,
        ];
    }

    /**
     * Game of the day. Everyone gets the same pick for a date; signed-in players
     * get one chosen for them: games they haven't tried or haven't played lately,
     * nudged towards genres they favourite. Stable for the whole day.
     *
     * @return array{game:Game, reason:string, done:bool}|null
     */
    public function dailyPick(?User $user = null, ?Carbon $date = null): ?array
    {
        $date = ($date ?? now())->toDateString();
        $games = Game::enabled()->whereNotNull('url')->orderBy('id')->get();
        if ($games->isEmpty()) {
            return null;
        }
        $hash = fn (string $s) => crc32($s);

        if (! $user) {
            $game = $games[$hash('daily|'.$date) % $games->count()];

            return ['game' => $game, 'reason' => __('Today’s pick for everyone'), 'done' => false];
        }

        $last = GameEvent::where('user_id', $user->id)->selectRaw('game_id, max(occurred_at) as last_at')->groupBy('game_id')->pluck('last_at', 'game_id');
        $favGenres = $user->favouriteGames()->pluck('genre')->filter()->countBy();
        $favIds = $user->favouriteGames()->pluck('games.id')->flip();

        $profile = $this->skillProfile($user);
        $scored = $games->map(function (Game $g) use ($last, $favGenres, $favIds, $date, $user, $hash, $profile) {
            $lastAt = isset($last[$g->id]) ? Carbon::parse($last[$g->id]) : null;
            $score = match (true) {
                ! $lastAt => 3,                                  // never tried
                $lastAt->lt(now()->subDays(14)) => 2,             // not played for a while
                $lastAt->lt(now()->subDays(3)) => 1,
                default => 0,
            };
            $score += min(2, (int) ($favGenres[$g->genre] ?? 0));
            if ($g->is_featured) {
                $score += 1;
            }
            $weak = $profile['weakest'];
            $trainsWeak = $profile['ready'] && $weak && (Skills::for($g->slug)[$weak] ?? 0) >= 2;
            if ($trainsWeak) {
                $score += 2;
            }
            $reason = match (true) {
                $trainsWeak => __('Builds your :skill', ['skill' => mb_strtolower(Skills::label($weak))]),
                ! $lastAt && ($favGenres[$g->genre] ?? 0) > 0 => __('New to you, and you like :genre games', ['genre' => Game::genreLabel($g->genre)]),
                ! $lastAt => __('A game you haven’t tried yet'),
                $lastAt->lt(now()->subDays(14)) => __('You haven’t played this in a while'),
                isset($favIds[$g->id]) => __('One of your favourites'),
                default => __('Picked for you today'),
            };

            // Tie-break per player per day so the pick rotates.
            return ['game' => $g, 'score' => $score * 1000 + $hash($date.'|'.$user->id.'|'.$g->id) % 1000, 'reason' => $reason];
        })->sortByDesc('score')->values();

        // Choose among the strongest few so it doesn't repeat the same top game every day.
        $top = $scored->take(min(5, $scored->count()));
        $pick = $top[$hash('pick|'.$date.'|'.$user->id) % $top->count()];
        $done = GameEvent::where('user_id', $user->id)->where('game_id', $pick['game']->id)->where('occurred_at', '>=', Carbon::parse($date)->startOfDay())->exists();

        return ['game' => $pick['game'], 'reason' => $pick['reason'], 'done' => $done];
    }
}
