<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\PlayerGameStat;
use App\Services\GameStatsService;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private GameStatsService $stats) {}

    public function __invoke(Request $request): View|Response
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

        $base = [
            'summary' => $this->stats->summaryFor($user),
            'suggested' => Game::enabled()->withCount('favouritedBy')->orderByDesc('is_featured')->orderByDesc('favourited_by_count')->orderBy('sort_order')->limit(4)->get(),
            'gameStats' => $gameStats,
            'ranks' => $ranks + $gameStats->mapWithKeys(fn ($s) => [$s->game_id => null])->all(),
            'favourites' => $user->favouriteGames()->enabled()->orderBy('name')->get(),
            'activity' => $activity,
        ];

        // Progress, daily pick, skills and recommendations are extras: if any of
        // them fails, log it and still show the rest of the dashboard.
        try {
            $progress = app(ProgressService::class);
            $extras = [
                'progress' => $progress->for($user),
                'daily' => $progress->dailyPick($user),
                'profile' => $progress->skillProfile($user),
                'recommended' => $progress->recommendations($user),
            ];

            return response(view('dashboard.index', $base + $extras)->render());
        } catch (Throwable $e) {
            report($e);

            return view('dashboard.index', $base + [
                'progress' => null, 'daily' => null, 'profile' => null, 'recommended' => collect(),
                // Admins see what failed, so it can be reported without server access.
                'dashError' => $user->is_admin ? class_basename($e).': '.$e->getMessage().' ('.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine().')' : null,
            ]);
        }
    }
}
