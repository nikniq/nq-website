<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\PlayerToken;
use App\Services\GameStatsService;
use App\Services\ProgressService;
use App\Support\GameSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GamesController extends Controller
{
    public function __construct(private GameStatsService $stats) {}

    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $favouriteIds = $user ? $user->favouriteGames()->pluck('games.id')->all() : [];

        $filters = [
            'q' => (string) $request->query('q', ''),
            'genre' => (string) $request->query('genre', ''),
            'featured' => $request->boolean('featured'),
            'dementia' => $request->boolean('dementia'),
            'favourites' => $user && $request->boolean('favourites'),
            'sort' => in_array($request->query('sort'), ['name', 'newest', 'popular'], true) ? $request->query('sort') : '',
            // Advanced search options (see App\Support\GameSearch).
            'in' => $request->query('in') === 'name' ? 'name' : '',
            'match' => $request->query('match') === 'any' ? 'any' : '',
        ];
        $search = new GameSearch($filters['q'], namesOnly: $filters['in'] === 'name', matchAny: $filters['match'] === 'any');

        $activeFiltersAny = (bool) ($filters['genre'] || $filters['featured'] || $filters['dementia'] || $filters['favourites'] || $filters['sort']);

        $games = Game::enabled()
            ->withCount('favouritedBy')
            ->filter($filters)
            ->when($filters['favourites'], fn ($q) => $q->whereIn('id', $favouriteIds ?: [0]))
            ->get();
        // Rank by relevance unless the visitor picked a sort order.
        $games = $search->apply($games, $favouriteIds, rank: $filters['sort'] === '');

        // Favourites float to the top for signed-in players (default order only).
        if ($favouriteIds && $filters['sort'] === '' && $search->isEmpty()) {
            $games = $games->sortBy(fn (Game $g) => in_array($g->id, $favouriteIds, true) ? 0 : 1, SORT_NUMERIC, false)->values();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'games' => $games->map(fn (Game $g) => [
                    'slug' => $g->slug, 'name' => $g->name, 'url' => $g->url,
                    'thumbnail' => $g->thumbnailUrl(), 'favourite' => in_array($g->id, $favouriteIds, true), 'dementia' => $g->is_dementia,
                ]),
            ]);
        }

        return view('games.index', [
            'games' => $games,
            'favouriteIds' => $favouriteIds,
            'query' => $filters['q'],
            'filters' => $filters,
            'genres' => Game::genres(),
            'recent' => ($user && $filters['q'] === '' && ! $activeFiltersAny) ? $this->stats->recentGamesFor($user) : collect(),
            'daily' => ($filters['q'] === '' && ! $activeFiltersAny) ? app(ProgressService::class)->dailyPick($user) : null,
            'activeFilters' => count(array_filter([$filters['genre'], $filters['featured'], $filters['dementia'], $filters['favourites']])),
        ]);
    }

    /** Names, genres and thumbnails for the search box's instant suggestions (in the current language). */
    public function suggest(): JsonResponse
    {
        return response()->json(Game::enabled()->orderBy('name')->get()->map(fn (Game $g) => [
            'n' => $g->name, 'g' => Game::genreLabel($g->genre), 'u' => route('games.show', $g), 't' => $g->webpUrl() ?? $g->thumbnailUrl(),
            's' => GameSearch::norm($g->name.' '.$g->genre.' '.Game::genreLabel($g->genre)),
        ])->values())->header('Cache-Control', 'public, max-age=300');
    }

    public function show(Request $request, Game $game): View
    {
        abort_unless($game->is_enabled, 404);
        $user = $request->user();

        return view('games.show', [
            'game' => $game,
            'isFavourite' => $user ? $user->hasFavourited($game) : false,
            'favouriteCount' => $game->favouritedBy()->count(),
            'leaderboard' => $this->stats->leaderboard($game, 10),
            'related' => $game->related(),
            'myStats' => $user ? $this->stats->statsFor($game, $user) : null,
            'myRank' => $user ? $this->stats->rankFor($game, $user) : null,
            'playerCount' => $game->stats()->count(),
            // Games with their own login never get a NikniQ token; don't promise them scores.
            'connected' => PlayerToken::where('game_id', $game->id)->exists(),
        ]);
    }

    /** Send the player to the game. Records a `launch` activity for signed-in players. */
    public function random(Request $request): RedirectResponse
    {
        $pool = Game::enabled()->whereNotNull('url')
            ->when($request->boolean('dementia'), fn ($q) => $q->where('is_dementia', true))
            ->pluck('id');

        // Don't repeat the last few surprises, and for players prefer games not played this week.
        $recent = collect($request->session()->get('surprise.recent', []));
        $played = $request->user()
            ? GameEvent::where('user_id', $request->user()->id)->where('occurred_at', '>=', now()->subWeek())->distinct()->pluck('game_id')
            : collect();
        $choices = $pool->diff($recent)->diff($played);
        if ($choices->isEmpty()) {
            $choices = $pool->diff($recent);
        }
        if ($choices->isEmpty()) {
            $choices = $pool;
        }

        $game = $choices->isEmpty() ? null : Game::find($choices->random());
        if (! $game) {
            return redirect()->route('games.index');
        }
        $request->session()->put('surprise.recent', $recent->push($game->id)->take(-min(5, max(1, $pool->count() - 1)))->values()->all());

        return redirect()->route('games.show', $game);
    }

    public function play(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->is_enabled && $game->url, 404);

        if ($user = $request->user()) {
            $this->stats->record($game, $user, ['event' => 'launch', 'metadata' => ['via' => 'portal']]);
        }

        return redirect()->away($game->url);
    }

    public function leaderboard(Game $game): View
    {
        abort_unless($game->is_enabled, 404);

        return view('games.leaderboard', [
            'game' => $game,
            'leaderboard' => $this->stats->leaderboard($game, (int) config('portal.leaderboard_max', 100)),
        ]);
    }
}
