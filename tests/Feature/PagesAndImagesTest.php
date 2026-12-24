<?php

namespace Tests\Feature;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesAndImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_and_terms_pages_are_linked_from_every_page(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy policy')->assertSee('Google Analytics');
        $this->get('/terms')->assertOk()->assertSee('Fair play');
        $this->get('/')->assertSee(route('privacy'))->assertSee(route('terms'));
        $this->get('/register')->assertSee(route('privacy'));
        $this->get('/sitemap.xml')->assertSee(route('privacy'));
    }

    public function test_webp_is_offered_when_a_sibling_file_exists(): void
    {
        $withWebp = Game::factory()->create(['slug' => 'chopper', 'thumbnail' => '/images/games/chopper.jpg']);
        $svgOnly = Game::factory()->create(['slug' => 'blockworld', 'thumbnail' => '/images/games/blockworld.svg']);

        $this->assertSame('/images/games/chopper.webp', $withWebp->webpUrl());
        $this->assertNull($svgOnly->webpUrl());
        // Local images carry ?v=<mtime> so replaced pictures beat the year-long browser cache.
        $v = filemtime(public_path('images/games/chopper.webp'));
        $this->get('/')->assertSee('srcset="/images/games/chopper.webp?v='.$v.'"', false)->assertSee('fetchpriority="high"', false);
        $this->assertSame('https://cdn.example/x.jpg', Game::versioned('https://cdn.example/x.jpg'));
        $this->assertSame('/images/games/missing.jpg', Game::versioned('/images/games/missing.jpg'));
    }

    public function test_new_game_page_invites_the_first_player_instead_of_showing_zeros(): void
    {
        $game = Game::factory()->create(['slug' => 'fresh', 'url' => 'https://fresh.nikniq.com']);
        \App\Models\PlayerToken::create(['game_id' => $game->id, 'user_id' => \App\Models\User::factory()->create()->id, 'token_hash' => 'x', 'expires_at' => now()->addDay()]);
        $this->get('/games/fresh')->assertSee('Be the first')->assertDontSee('>Players<', false);
    }

    public function test_game_without_nikniq_sign_in_does_not_promise_scores(): void
    {
        Game::factory()->create(['slug' => 'ownlogin', 'url' => 'https://ownlogin.nikniq.com']);
        $this->get('/games/ownlogin')->assertSee('Opens ownlogin.nikniq.com.')->assertDontSee('Your scores are saved')->assertDontSee('Top players');
    }

    public function test_only_games_added_after_the_first_catalogue_are_marked_new(): void
    {
        $stale = Game::factory()->create(['slug' => 'stale-one', 'created_at' => now()->subDays(45)]);
        $older = Game::factory()->create(['slug' => 'older-one', 'created_at' => now()->subDays(10)]);
        $fresh = Game::factory()->create(['slug' => 'fresh-one', 'created_at' => now()->subDays(2)]);

        $this->assertFalse($stale->isNew()); // first import, and past 30 days
        $this->assertTrue($older->isNew());
        $this->assertTrue($fresh->isNew());
        $this->get('/games/fresh-one')->assertSee('✦ New');
        $this->get('/?q=is:new')->assertSee('fresh-one')->assertDontSee('/games/stale-one"', false);
    }

    public function test_a_fresh_install_marks_no_game_new(): void
    {
        $a = Game::factory()->create(['slug' => 'one', 'created_at' => now()]);
        Game::factory()->create(['slug' => 'two', 'created_at' => now()]);

        $this->assertFalse($a->isNew());
    }

    public function test_surprise_me_does_not_repeat_recent_picks(): void
    {
        foreach (range(1, 4) as $i) {
            Game::factory()->create(['slug' => "g{$i}", 'url' => "https://g{$i}.nikniq.com"]);
        }
        $seen = [];
        foreach (range(1, 3) as $_) {
            $seen[] = $this->get('/games/random')->assertRedirect()->headers->get('Location');
        }
        $this->assertCount(3, array_unique($seen));
    }
}
