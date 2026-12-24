@extends('layouts.app')
@section('title', $query !== '' ? __('Search: :query', ['query' => $query]) : ($filters['genre'] !== '' ? __(':genre games', ['genre' => $filters['genre']]) : ($filters['dementia'] ? __('Dementia-friendly games') : __('Retro & Arcade games'))))
@section('description', __('Play :count free browser games on :site: arcade classics, puzzles, strategy and dementia-friendly picks. One account keeps your favourites and scores across every game.', ['count' => \App\Models\Game::enabled()->count(), 'site' => config('portal.name')]))
@section('jsonld')
<script type="application/ld+json">{!! json_encode([
    '@@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'WebSite', 'name' => config('portal.name'), 'url' => url('/'), 'potentialAction' => ['@type' => 'SearchAction', 'target' => url('/').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
        ['@type' => 'ItemList', 'itemListElement' => $games->values()->map(fn ($g, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $g->name, 'url' => route('games.show', $g)])->all()],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
@section('content')
    @php($showcase = ($query === '' && ! $activeFilters && $filters['sort'] === '') ? $games->filter(fn ($g) => $g->thumbnailUrl())->sortByDesc('is_featured')->take(8)->values() : collect())
    @php($link = fn (array $changes) => route('games.index', array_filter(array_merge(request()->query(), $changes), fn ($v) => $v !== '' && $v !== null && $v !== false && $v !== 0)))

    <div class="page-head">
        <h1>{{ __('Retro & Arcade games') }}</h1>
        <p class="sub">{{ __(':count free games that run in your browser.', ['count' => \App\Models\Game::enabled()->count()]) }} @guest{!! __(':link to keep your favourites and scores.', ['link' => '<a href="'.e(route('register')).'">'.e(__('Create a free account')).'</a>']) !!}@else {{ __('Pick up where you left off, or try something new.') }}@endguest</p>
    </div>

    <form class="search-wrap" method="get" action="{{ route('games.index') }}" role="search">
        @php($advCount = ($filters['in'] ? 1 : 0) + ($filters['match'] ? 1 : 0))
        <div class="searchbar">
            <span class="search-field">
            <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $query }}" placeholder="{{ __('Search :count games', ['count' => \App\Models\Game::enabled()->count()]) }}" aria-label="{{ __('Search games') }}"
                   role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="search-suggest" autocomplete="off">
            <kbd class="hide-sm" aria-hidden="true">/</kbd>
            </span>
            <button class="btn search-go" type="submit"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><span>{{ __('Search') }}</span></button>
            <details class="adv-search">
                <summary class="btn ghost adv-toggle">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                    {{ __('Advanced search') }}
                    @if($advCount)<span class="adv-count">{{ $advCount }}</span>@endif
                    <span class="adv-caret" aria-hidden="true">▾</span>
                </summary>
                <div class="adv-body">
                    <fieldset>
                        <legend>{{ __('Search in') }}</legend>
                        <label><input type="radio" name="in" value="" @checked($filters['in'] === '')> {{ __('Names, genres and descriptions') }}</label>
                        <label><input type="radio" name="in" value="name" @checked($filters['in'] === 'name')> {{ __('Names only') }}</label>
                    </fieldset>
                    <fieldset>
                        <legend>{{ __('Match') }}</legend>
                        <label><input type="radio" name="match" value="" @checked($filters['match'] === '')> {{ __('All words') }}</label>
                        <label><input type="radio" name="match" value="any" @checked($filters['match'] === 'any')> {{ __('Any word') }}</label>
                    </fieldset>
                    <div class="adv-tips">
                        <p class="adv-title">{{ __('Search tips') }}</p>
                        <ul>
                            <li><code>"power pellets"</code> {{ __('exact phrase') }}</li>
                            <li><code>-memory</code> {{ __('leave out games that mention a word') }}</li>
                            <li><code>genre:puzzle</code> {{ __('only one genre') }}</li>
                            <li><code>is:calm</code> {{ __('dementia-friendly games') }} · <code>is:featured</code> · <code>is:new</code> · <code>is:favourite</code></li>
                        </ul>
                        <p class="muted">{{ __('Small typos are forgiven, so "tetrs" still finds Tetris.') }}</p>
                    </div>
                </div>
            </details>
            <ul class="suggest" id="search-suggest" data-src="{{ route('games.suggest', ['lang' => app()->getLocale()]) }}" role="listbox" aria-label="{{ __('Suggestions') }}" hidden></ul>
        </div>
        @foreach(['genre', 'featured', 'dementia', 'favourites', 'sort'] as $keep)
            @if(!empty($filters[$keep]))<input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] === true ? 1 : $filters[$keep] }}">@endif
        @endforeach
        @if($advCount)
        <div class="adv-row">
            <span class="adv-active">
                @if($filters['in'] === 'name')<span class="chip on">{{ __('Names only') }}</span>@endif
                @if($filters['match'] === 'any')<span class="chip on">{{ __('Any word') }}</span>@endif
            </span>
        </div>
        @endif
    </form>

    @if($showcase->isNotEmpty())
        <section class="showcase" aria-roledescription="carousel" aria-label="{{ __('Featured games') }}" data-showcase>
            <div class="sc-track" tabindex="0">
                @foreach($showcase as $i => $g)
                    @php($img = \App\Models\Game::versioned($g->webpUrl() ?? $g->thumbnailUrl()))
                    <article class="sc-slide" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $showcase->count() }}: {{ $g->name }}">
                        <img class="sc-bg" src="{{ $img }}" alt="" @if($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async">
                        <div class="sc-copy">
                            <span class="eyebrow">@if($g->is_featured)★ {{ __('Featured game') }}@else{{ \App\Models\Game::genreLabel($g->genre) }}@endif</span>
                            <h2><a href="{{ route('games.show', $g) }}">{{ $g->name }}</a></h2>
                            <p>{{ \Illuminate\Support\Str::limit($g->localDescription(), 140) }}</p>
                            <div class="row">
                                @if($g->url)<a class="btn big" href="{{ route('games.play', $g) }}">▶&nbsp; {{ __('Play now') }}</a>@endif
                                <a class="btn big ghost" href="{{ route('games.show', $g) }}">{{ __('About the game') }}</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            @if($showcase->count() > 1)
                <button type="button" class="sc-nav prev" data-sc-prev aria-label="{{ __('Previous') }}">‹</button>
                <button type="button" class="sc-nav next" data-sc-next aria-label="{{ __('Next') }}">›</button>
                <div class="sc-dots">@foreach($showcase as $i => $g)<button type="button" data-sc-dot="{{ $i }}" aria-label="{{ $g->name }}" @if($i === 0) aria-current="true" @endif></button>@endforeach</div>
            @endif
        </section>
        <script>
        (function(){var r=document.currentScript.previousElementSibling,t=r.querySelector('.sc-track'),s=t.children,d=r.querySelectorAll('[data-sc-dot]'),cur=0,timer;
        function go(i){i=(i+s.length)%s.length;t.scrollTo({left:s[i].offsetLeft,behavior:'smooth'});}
        t.addEventListener('scroll',function(){var i=Math.round(t.scrollLeft/t.clientWidth);if(i!==cur){cur=i;d.forEach(function(b,k){b.toggleAttribute('aria-current',k===i);});}},{passive:true});
        r.querySelectorAll('[data-sc-dot]').forEach(function(b){b.onclick=function(){go(+b.dataset.scDot);};});
        var p=r.querySelector('[data-sc-prev]'),n=r.querySelector('[data-sc-next]');if(p){p.onclick=function(){go(cur-1);};n.onclick=function(){go(cur+1);};}
        t.addEventListener('keydown',function(e){if(e.key==='ArrowRight'){go(cur+1);e.preventDefault();}if(e.key==='ArrowLeft'){go(cur-1);e.preventDefault();}});
        var calm=matchMedia('(prefers-reduced-motion: reduce)').matches||document.documentElement.dataset.calm==='1';
        function play(){stop();if(!calm&&s.length>1)timer=setInterval(function(){go(cur+1);},6000);}function stop(){clearInterval(timer);}
        ['pointerenter','focusin','touchstart'].forEach(function(e){r.addEventListener(e,stop,{passive:true});});r.addEventListener('pointerleave',play);play();})();
        </script>
    @endif

    @if($daily)@include('games._daily', ['daily' => $daily])@endif

    <div class="finder">

        <nav class="filters" aria-label="{{ __('Filter games') }}">
            <div class="chips genres">
                <a class="chip {{ $filters['genre'] === '' ? 'on' : '' }}" @if($filters['genre'] === '') aria-current="true" @endif href="{{ $link(['genre' => '']) }}">{{ __('All') }}</a>
                @foreach($genres as $genre)
                    <a class="chip {{ $filters['genre'] === $genre ? 'on' : '' }}" @if($filters['genre'] === $genre) aria-current="true" @endif href="{{ $link(['genre' => $filters['genre'] === $genre ? '' : $genre]) }}">{{ \App\Models\Game::genreLabel($genre) }}</a>
                @endforeach
            </div>
            <div class="filter-row">
                <div class="chips">
                    <a class="chip pink {{ $filters['featured'] ? 'on' : '' }}" @if($filters['featured']) aria-current="true" @endif href="{{ $link(['featured' => $filters['featured'] ? '' : 1]) }}">★ {{ __('Featured') }}</a>
                    <a class="chip calm {{ $filters['dementia'] ? 'on' : '' }}" @if($filters['dementia']) aria-current="true" @endif href="{{ $link(['dementia' => $filters['dementia'] ? '' : 1]) }}" title="{{ __('Calm pace, simple rules, no time pressure') }}">☺ {{ __('Dementia-friendly') }}</a>
                    @auth<a class="chip gold {{ $filters['favourites'] ? 'on' : '' }}" @if($filters['favourites']) aria-current="true" @endif href="{{ $link(['favourites' => $filters['favourites'] ? '' : 1]) }}">♥ {{ __('My favourites') }}</a>@endauth
                </div>
                <form class="sort" method="get" action="{{ route('games.index') }}">
                    @foreach(['q', 'genre', 'featured', 'dementia', 'favourites'] as $keep)
                        @if(!empty($filters[$keep]))<input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] === true ? 1 : $filters[$keep] }}">@endif
                    @endforeach
                    <label for="sort">{{ __('Sort by') }}</label>
                    <select id="sort" name="sort" onchange="this.form.submit()">
                        @foreach(['' => __('Featured first'), 'popular' => __('Most favourited'), 'name' => __('A to Z'), 'newest' => __('Newest')] as $key => $label)
                            <option value="{{ $key }}" @selected($filters['sort'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="btn sm" type="submit">{{ __('Sort') }}</button></noscript>
                </form>
            </div>
        </nav>
    </div>

    @if($recent->isNotEmpty())
        <section aria-labelledby="recent-h" class="shelf">
            <h2 id="recent-h" class="section-title">{{ __('Continue playing') }}</h2>
            <div class="grid">
                @foreach($recent as $game)
                    @include('games._card', ['game' => $game])
                @endforeach
            </div>
        </section>
    @endif

    @if($games->isEmpty())
        <div class="empty">
            <p class="empty-icon" aria-hidden="true">🕹️</p>
            <p><strong>{{ $query !== '' ? __('No games match “:query”.', ['query' => $query]) : __('No games match these filters.') }}</strong></p>
            @php($all = \App\Models\Game::enabled()->get())
            @php($needle = \Illuminate\Support\Str::lower($query))
            @php($close = $query !== '' ? $all->map(fn ($g) => [$g, levenshtein($needle, \Illuminate\Support\Str::lower($g->name))])->filter(fn ($p) => $p[1] <= max(2, intdiv(strlen($needle), 3)))->sortBy(fn ($p) => $p[1])->first() : null)
            @if($close)<p>{!! __('Did you mean :link?', ['link' => '<a href="'.e(route('games.show', $close[0])).'"><strong>'.e($close[0]->name).'</strong></a>']) !!}</p>@endif
            @php($anyHelps = str_word_count($query) > 1 && request('match') !== 'any' && (new \App\Support\GameSearch($query, namesOnly: request('in') === 'name', matchAny: true))->apply($all, rank: false)->isNotEmpty())
            @if($anyHelps)
                <a class="btn" href="{{ route('games.index', array_merge(request()->query(), ['match' => 'any'])) }}">{{ __('Match any word instead') }}</a>
            @endif
            <a class="btn @if($anyHelps) ghost @endif" href="{{ route('games.index') }}">{{ __('Show all games') }}</a>
            <a class="btn ghost" href="{{ route('games.random') }}">🎲 {{ __('Surprise me') }}</a>
        </div>
        @php($picks = $all->where('is_featured', true)->take(4))
        @if($picks->isNotEmpty())
            <h2 class="section-title" style="margin-top:2rem">{{ __('Popular picks') }}</h2>
            <div class="grid">@foreach($picks as $game)@include('games._card', ['game' => $game])@endforeach</div>
        @endif
    @else
        <div class="section-head">
            <h2 class="section-title">{{ $query !== '' ? __('Results') : ($filters['genre'] !== '' ? __(':genre games', ['genre' => $filters['genre']]) : ($filters['dementia'] ? __('Dementia-friendly games') : __('All games'))) }}</h2>
            <span class="count">{{ trans_choice('{0} :count games|{1} :count game|[2,*] :count games', $games->count()) }}</span>
            <a class="clear" href="{{ route('games.random', $filters['dementia'] ? ['dementia' => 1] : []) }}" title="{{ __('Open a random game') }}">🎲 {{ __('Surprise me') }}</a>
            @if($query !== '' || $activeFilters)<a class="clear" href="{{ route('games.index') }}">{{ __('Clear filters') }} ✕</a>@endif
        </div>
        @if($filters['dementia'])<p class="muted" style="margin:-.4rem 0 1rem">{{ __('Calm pace, simple rules and no time pressure, suitable for players living with dementia.') }}</p>@endif
        <p class="muted live-empty" hidden>{{ __('No games match that search. Press Enter to search descriptions too.') }}</p>
        <div class="grid" data-live>
            @foreach($games as $game)
                @include('games._card', ['game' => $game, 'eager' => $loop->index < 4 && $recent->isEmpty()])
            @endforeach
        </div>
    @endif
@endsection
