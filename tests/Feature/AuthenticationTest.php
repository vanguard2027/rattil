<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_and_login_page_are_available_without_an_account(): void
    {
        $this->get('/')->assertOk()->assertSee('رَتِّل');
        $this->get('/login')->assertOk()->assertSee('اسم المستخدم');
    }

    public function test_a_user_can_log_in_and_reaches_their_role_dashboard(): void
    {
        $user = User::factory()->create([
            'username' => 'teacher-one',
            'password' => 'correct-password',
            'role' => User::ROLE_TEACHER,
        ]);

        $this->post('/login', [
            'username' => 'teacher-one',
            'password' => 'correct-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('teacher.dashboard'));
        $this->get(route('teacher.dashboard'))->assertOk();
    }

    public function test_invalid_or_inactive_credentials_are_rejected(): void
    {
        User::factory()->create([
            'username' => 'inactive-user',
            'password' => 'correct-password',
            'is_active' => false,
        ]);

        $this->from('/login')->post('/login', [
            'username' => 'inactive-user',
            'password' => 'correct-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_role_routes_reject_other_authenticated_roles_and_logout_clears_session(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_STUDENT]);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_security_headers_are_set_and_authenticated_pages_are_not_cached(): void
    {
        $this->get('/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
        $this->actingAs($student)->get(route('student.dashboard'))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Pragma', 'no-cache');
    }
}
