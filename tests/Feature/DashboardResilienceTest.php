<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\PlayerGameStat;
use App\Models\User;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DashboardResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_still_loads_when_progress_fails_and_admins_see_why(): void
    {
        $this->mock(ProgressService::class, fn ($m) => $m->shouldReceive('for')->andThrow(new RuntimeException('boom')));

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()->assertSee('Favourites')->assertDontSee('boom');

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('RuntimeException: boom');
    }

    public function test_stats_rows_without_plays_do_not_break_the_skills_profile(): void
    {
        $user = User::factory()->create();
        foreach (['chess', 'tetris', 'not-mapped'] as $slug) {
            PlayerGameStat::create(['user_id' => $user->id, 'game_id' => Game::factory()->create(['slug' => $slug])->id, 'plays' => 0, 'wins' => 0, 'total_score' => 0]);
        }

        $admin = $user->forceFill(['is_admin' => true]);
        $admin->save();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('Admin only')->assertSee('Your skills profile');
    }
}
