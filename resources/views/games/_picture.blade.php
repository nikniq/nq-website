@php($webp = $game->webpUrl())
<picture>
    @if($webp)<source srcset="{{ \App\Models\Game::versioned($webp) }}" type="image/webp">@endif
    <img src="{{ \App\Models\Game::versioned($game->thumbnailUrl()) }}" alt="{{ $alt ?? '' }}" width="640" height="360" @if($eager ?? false) fetchpriority="high" @else loading="lazy" @endif decoding="async" onerror="this.style.visibility='hidden'">
</picture>
