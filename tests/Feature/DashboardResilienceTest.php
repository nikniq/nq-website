<?php

namespace Tests\Feature;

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
}
