{{-- Game of the day. Needs: $daily (ProgressService::dailyPick result). --}}
@php($g = $daily['game'])
<section class="daily-pick @if($daily['done']) is-done @endif" aria-labelledby="daily-h">
    <a class="dp-art" href="{{ route('games.show', $g) }}" tabindex="-1" aria-hidden="true">
        @if($g->thumbnailUrl())@include('games._picture', ['game' => $g, 'alt' => ''])@else<span class="thumb-fallback">🎮</span>@endif
    </a>
    <div class="dp-copy">
        <span class="eyebrow">📅 {{ __('Game of the day') }} · {{ now()->translatedFormat('j M') }}</span>
        <h2 id="daily-h"><a href="{{ route('games.show', $g) }}">{{ $g->name }}</a></h2>
        <p class="dp-reason">{{ $daily['reason'] }}</p>
        <div class="row">
            @if($daily['done'])
                <span class="dp-done">✓ {{ __('Played today. Come back tomorrow for a new pick!') }}</span>
                <a class="btn ghost" href="{{ route('games.play', $g) }}">▶ {{ __('Play again') }}</a>
            @else
                <a class="btn" href="{{ route('games.play', $g) }}">▶ {{ __('Play today’s game') }}</a>
            @endif
        </div>
    </div>
</section>
