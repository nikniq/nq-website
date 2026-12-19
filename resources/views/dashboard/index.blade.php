@extends('layouts.app')
@section('title', __('My dashboard'))
@section('content')
    <h1>{{ __('Hi, :name', ['name' => auth()->user()->name]) }}</h1>
    <p class="sub">{{ __('Your scores and activity from every game on the portal, in one place.') }}</p>

    @if(! empty($dashError))<div class="flash error" role="alert"><strong>Admin only: part of the dashboard failed and was skipped.</strong><br><code style="white-space:pre-wrap">{{ $dashError }}</code></div>@endif
    @if($daily)@include('games._daily', ['daily' => $daily])@endif

    @php($isNew = $summary['games'] === 0 && ($progress['explored'] ?? 0) === 0)
    @if(! $progress && ! $isNew)
    @elseif($isNew)
        <h2 style="margin-top:.4rem">{{ __('Get started') }}</h2>
        <ol class="steps">
            <li><strong>{{ __('Pick a game') }}</strong>{!! __('Browse the :link or try one of the picks below.', ['link' => '<a href="'.e(route('games.index')).'">'.e(__('catalogue')).'</a>']) !!}</li>
            <li><strong>{{ __('Sign in inside the game') }}</strong>{{ __('Choose “Sign in with NikniQ” in the game so your scores come back here.') }}</li>
            <li><strong>{{ __('Star your favourites') }}</strong>{{ __('Tap ☆ on any game to keep it at the top of your list.') }}</li>
        </ol>
        <p class="muted new-note">{{ __('Your streak, progress and skills profile will appear here after your first game.') }}</p>
    @else
    @php($st = $progress['streak'])
    <section class="progress-panel" aria-labelledby="progress-h">
        <h2 id="progress-h">{{ __('Your progress') }}</h2>
        <div class="pg-grid">
            <div class="pg-tile streak @if($st['current'] > 0) on @endif">
                <div class="v">🔥 {{ $st['current'] }}</div>
                <div class="l">{{ trans_choice('{1} day streak|[0,*] day streak', $st['current']) }}</div>
                <div class="s">@if($st['current'] > 0 && ! $st['today']){{ __('Play today to keep it going!') }}@else{{ __('Best: :n days', ['n' => $st['best']]) }}@endif</div>
            </div>
            <div class="pg-tile">
                <div class="v">{{ $progress['explored'] }}<small> / {{ $progress['totalGames'] }}</small></div>
                <div class="l">{{ __('Games explored') }}</div>
                <div class="pg-bar" role="img" aria-label="{{ __(':a of :b games explored', ['a' => $progress['explored'], 'b' => $progress['totalGames']]) }}"><span style="width:{{ $progress['totalGames'] ? round($progress['explored'] / $progress['totalGames'] * 100) : 0 }}%"></span></div>
            </div>
            <div class="pg-tile">
                <div class="v">{{ number_format($progress['daysPlayed']) }}</div>
                <div class="l">{{ __('Days played') }}</div>
                <div class="pg-cal" role="img" aria-label="{{ __('Active on :n of the last 28 days', ['n' => $progress['calendar']->where('active', true)->count()]) }}">
                    @foreach($progress['calendar'] as $d)<i @class(['on' => $d->active]) title="{{ $d->date->translatedFormat('D j M') }}"></i>@endforeach
                </div>
            </div>
        </div>
        <ul class="pg-badges" aria-label="{{ __('Milestones') }}">
            @foreach($progress['milestones'] as $m)
                <li @class(['done' => $m->done])><span aria-hidden="true">{{ $m->icon }}</span> {{ $m->label }}@if($m->done)<span class="sr-only"> ({{ __('achieved') }})</span>@endif</li>
            @endforeach
        </ul>
    </section>

    <section class="skills-panel" aria-labelledby="skills-h">
        <h2 id="skills-h">{{ __('Your skills profile') }}</h2>
        <p class="muted">@if($profile['ready']){{ __('Built from the games you play and how well you do. Strongest: :a. Most room to grow: :b.', ['a' => \App\Support\Skills::label($profile['strongest']), 'b' => mb_strtolower(\App\Support\Skills::label($profile['weakest']))]) }}@else{{ __('Play a few different games while signed in and your profile will fill in.') }}@endif</p>
        <div class="skill-bars">
            @foreach($profile['skills'] as $key => $sk)
                <div class="skill-row" @if($key === $profile['weakest'] && $profile['ready']) data-focus @endif>
                    <span class="sk-name"><span aria-hidden="true">{{ \App\Support\Skills::icon($key) }}</span> {{ \App\Support\Skills::label($key) }}</span>
                    <span class="sk-track" role="img" aria-label="{{ \App\Support\Skills::label($key) }}: {{ $sk['score'] }} / 100"><span class="sk-fill sk-{{ $key }}" style="width:{{ max(2, $sk['score']) }}%"></span></span>
                    <span class="sk-val">{{ $sk['score'] }}</span>
                </div>
            @endforeach
        </div>
        <p class="muted sk-note">{{ __('Just for fun: a guide to what you practise, not a medical or cognitive test.') }}</p>
    </section>

    @endif

    @if($recommended->isNotEmpty())
        <h2>{{ $isNew ? __('Good games to start with') : __('Recommended for you') }}</h2>
        <div class="rec-grid">
            @foreach($recommended as $r)
                <a class="rec-card" href="{{ route('games.show', $r['game']) }}">
                    <span class="rec-art">@if($r['game']->thumbnailUrl())@include('games._picture', ['game' => $r['game'], 'alt' => ''])@else<span class="thumb-fallback">🎮</span>@endif</span>
                    <strong>{{ $r['game']->name }}</strong>
                    <span class="rec-why">{{ $r['reason'] }}</span>
                    <span class="muted rec-skills">{{ __('Trains :skills', ['skills' => mb_strtolower($r['skills'])]) }}</span>
                </a>
            @endforeach
        </div>
    @endif

    @if($summary['games'] === 0)
        <h2>{{ __('Popular right now') }}</h2>
        <div class="grid" style="margin-bottom:1.2rem">
            @foreach($suggested->reject(fn ($g) => $recommended->contains(fn ($r) => $r['game']->is($g))) as $game)
                @include('games._card', ['game' => $game, 'favouriteIds' => $favourites->pluck('id')->all()])
            @endforeach
        </div>
    @else
    <div class="stats">
        <div class="stat"><div class="v">{{ $summary['games'] }}</div><div class="l">{{ __('Games played') }}</div></div>
        <div class="stat"><div class="v">{{ number_format($summary['plays']) }}</div><div class="l">{{ __('Plays') }}</div></div>
        <div class="stat"><div class="v">{{ number_format($summary['wins']) }}</div><div class="l">{{ __('Wins') }}</div></div>
        <div class="stat"><div class="v">{{ number_format($summary['total_score']) }}</div><div class="l">{{ __('Total score') }}</div></div>
        <div class="stat"><div class="v">{{ \Carbon\CarbonInterval::seconds($summary['total_duration_seconds'])->cascade()->forHumans(['short' => true, 'parts' => 2]) ?: '0s' }}</div><div class="l">{{ __('Time played') }}</div></div>
    </div>
    @endif

    <h2>{{ __('Favourites') }}</h2>
    @if($favourites->isEmpty())
        <p class="muted">{{ __('No favourites yet.') }} {!! __('Tap ☆ on any game in the :link.', ['link' => '<a href="'.e(route('games.index')).'">'.e(__('catalogue')).'</a>']) !!}</p>
    @else
        <div class="grid">
            @foreach($favourites as $game)
                @include('games._card', ['game' => $game, 'favouriteIds' => $favourites->pluck('id')->all()])
            @endforeach
        </div>
    @endif

    @if($summary['games'] > 0 || $activity->isNotEmpty())
    <h2>{{ __('Your games') }}</h2>
    @if($gameStats->isEmpty())
        <p class="muted">{{ __('Play a game that is signed in with your NikniQ account and its scores will show up here.') }}</p>
    @else
        <div class="table-scroll"><table>
            <thead><tr><th>{{ __('Game') }}</th><th class="num">{{ __('Best') }}</th><th class="num">{{ __('Rank') }}</th><th class="num">{{ __('Plays') }}</th><th class="num">{{ __('Wins') }}</th><th>{{ __('Last level') }}</th><th>{{ __('Last played') }}</th></tr></thead>
            <tbody>
            @foreach($gameStats as $s)
                <tr>
                    <td><a href="{{ route('games.show', $s->game) }}">{{ $s->game->name }}</a></td>
                    <td class="num">{{ $s->best_score !== null ? number_format($s->best_score) : '—' }}</td>
                    <td class="num">{{ $ranks[$s->game_id] ? '#'.$ranks[$s->game_id] : '—' }}</td>
                    <td class="num">{{ $s->plays }}</td>
                    <td class="num">{{ $s->wins }}</td>
                    <td>{{ $s->last_level ?? '—' }}</td>
                    <td class="muted">{{ $s->last_played_at?->diffForHumans() ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif

    <h2>{{ __('Recent activity') }}</h2>
    @if($activity->isEmpty())
        <p class="muted">{{ __('Nothing yet.') }}</p>
    @else
        @php($eventLabels = ['game_over' => __('Game finished'), 'launch' => __('Opened'), 'checkpoint' => __('Checkpoint'), 'level_complete' => __('Level complete'), 'win' => __('Won')])
        @foreach($activity->chunk(8) as $i => $chunk)
            @if($i === 1)<details class="more-activity"><summary>{{ __('Show all :n', ['n' => $activity->count()]) }}</summary>@endif
            @if($i <= 1)<div class="table-scroll"><table>
            <thead><tr><th>{{ __('When') }}</th><th>{{ __('Game') }}</th><th>{{ __('Event') }}</th><th class="num">{{ __('Score') }}</th><th>{{ __('Level') }}</th><th>{{ __('Result') }}</th></tr></thead>
            <tbody>@endif
            @foreach($chunk as $e)
                <tr>
                    <td class="muted" title="{{ $e->occurred_at }}">{{ $e->occurred_at->diffForHumans() }}</td>
                    <td>@if($e->game)<a href="{{ route('games.show', $e->game) }}">{{ $e->game->name }}</a>@else—@endif</td>
                    <td>{{ $eventLabels[$e->event] ?? \Illuminate\Support\Str::ucfirst(str_replace(['_', '-'], ' ', $e->event)) }}</td>
                    <td class="num">{{ $e->score !== null ? number_format($e->score) : '' }}</td>
                    <td>{{ $e->level }}</td>
                    <td>@if($e->won === true)<span style="color:var(--ok)">{{ __('Won') }}</span>@elseif($e->won === false)<span class="muted">{{ __('Lost') }}</span>@endif</td>
                </tr>
            @endforeach
            @if($i === 0 || $loop->last)</tbody>
        </table></div>@endif
            @if($i >= 1 && $loop->last)</details>@endif
        @endforeach
    @endif
    @endif
@endsection
