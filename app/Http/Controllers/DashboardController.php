<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\PlayerGameStat;
use App\Services\GameStatsService;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private GameStatsService $stats) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $gameStats = PlayerGameStat::with('game')
            ->where('user_id', $user->id)
            ->orderByDesc('last_played_at')
            ->get()
            ->filter(fn (PlayerGameStat $s) => $s->game !== null);

        $ranks = $this->stats->ranksFor($user);

        $activity = GameEvent::with('game:id,name,slug')
            ->where('user_id', $user->id)
            ->orderByDesc('occurred_at')
            ->limit((int) config('portal.activity_limit', 30))
            ->get();

        return view('dashboard.index', [
            'summary' => $this->stats->summaryFor($user),
            'suggested' => Game::enabled()->withCount('favouritedBy')->orderByDesc('is_featured')->orderByDesc('favourited_by_count')->orderBy('sort_order')->limit(4)->get(),
            'gameStats' => $gameStats,
            'ranks' => $ranks + $gameStats->mapWithKeys(fn ($s) => [$s->game_id => null])->all(),
            'favourites' => $user->favouriteGames()->enabled()->orderBy('name')->get(),
            'activity' => $activity,
            'progress' => app(ProgressService::class)->for($user),
            'daily' => app(ProgressService::class)->dailyPick($user),
            'profile' => app(ProgressService::class)->skillProfile($user),
            'recommended' => app(ProgressService::class)->recommendations($user),
        ]);
    }
}
