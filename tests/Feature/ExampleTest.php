<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Unauthenticated visitors must be redirected to login across protected pages and blocked from APIs/admin.
     */
    public function test_the_application_redirects_guests_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/akun')->assertRedirect('/login');
        $this->get('/posts')->assertRedirect('/login');
        $this->get('/gallery')->assertRedirect('/login');
        $this->get('/workspace')->assertRedirect('/login');
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/inbox')->assertRedirect('/login');
        $this->get('/agents')->assertRedirect('/login');
        $this->get('/admin/users')->assertRedirect('/login');
        $this->get('/admin/sso')->assertRedirect('/login');
        $this->get('/admin/whatsapp')->assertRedirect('/login');

        $this->getJson('/api/accounts')->assertUnauthorized();
        $this->getJson('/api/gallery')->assertUnauthorized();

        // Login page remains accessible to guests
        $this->get('/login')->assertOk();

        // Non-admin user cannot access admin routes
        $regularUser = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);
        $this->actingAs($regularUser)->get('/admin/users')->assertForbidden();
        $this->actingAs($regularUser)->get('/admin/sso')->assertForbidden();
        $this->actingAs($regularUser)->get('/admin/whatsapp')->assertForbidden();
    }
}
