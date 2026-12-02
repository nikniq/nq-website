<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use App\Services\GameStatsService;
use App\Services\ProgressService;
use App\Support\Skills;
use Database\Seeders\GamesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressAndSkillsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_seeded_game_has_skills(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(GamesSeeder::GAMES), array_keys(Skills::GAMES))));
        foreach (Skills::GAMES as $slug => $skills) {
            $this->assertSame([], array_diff(array_keys($skills), array_keys(Skills::ALL)), $slug);
        }
    }

    public function test_streak_counts_consecutive_days(): void
    {
        $user = User::factory()->create();
        $game = Game::factory()->create(['slug' => 'chess']);
        $stats = app(GameStatsService::class);
        foreach ([0, 1, 2, 5, 6] as $daysAgo) {
            $stats->record($game, $user, ['event' => 'game_over', 'score' => 10, 'occurred_at' => now()->subDays($daysAgo)->toIso8601String()]);
        }
        $streak = app(ProgressService::class)->streak($user);
        $this->assertSame(3, $streak['current']);
        $this->assertTrue($streak['today']);
        $this->assertGreaterThanOrEqual(3, $streak['best']);
    }

    public function test_daily_pick_is_stable_and_profile_drives_recommendations(): void
    {
        Game::factory()->create(['slug' => 'chess', 'url' => 'https://chess.nikniq.com']);
        Game::factory()->create(['slug' => 'reversi', 'url' => 'https://reversi.nikniq.com']);
        $memory = Game::factory()->create(['slug' => 'lawyer-memory', 'url' => 'https://lawyermemory.nikniq.com']);
        $progress = app(ProgressService::class);

        $this->assertSame($progress->dailyPick()['game']->id, $progress->dailyPick()['game']->id);

        $user = User::factory()->create();
        $stats = app(GameStatsService::class);
        foreach (['chess', 'reversi'] as $slug) {
            for ($i = 0; $i < 6; $i++) {
                $stats->record(Game::where('slug', $slug)->first(), $user, ['event' => 'game_over', 'score' => 100, 'won' => true, 'occurred_at' => now()->subDays(3)->toIso8601String()]);
            }
        }
        $profile = $progress->skillProfile($user);
        $this->assertTrue($profile['ready']);
        $this->assertSame('strategy', $profile['strongest']);
        $this->assertGreaterThan($profile['skills']['memory']['score'], $profile['skills']['logic']['score']);
        $this->assertSame($memory->id, $progress->recommendations($user, 1)->first()['game']->id);

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Your skills profile')->assertSee('Recommended for you')->assertSee('Game of the day')->assertSee('Your progress');
        $this->get('/')->assertOk()->assertSee('Game of the day');
        $this->get('/games/chess')->assertOk()->assertSee('Strategy');
    }
}
