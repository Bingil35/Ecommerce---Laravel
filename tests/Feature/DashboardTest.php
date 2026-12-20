<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_are_sent_from_the_dashboard_to_the_home_page()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('home'));
    }

    public function test_the_dashboard_redirect_keeps_the_query_string()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard', ['verified' => 1]))
            ->assertRedirect(route('home', ['verified' => 1]));
    }
}
