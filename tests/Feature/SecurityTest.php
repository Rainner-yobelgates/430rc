<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate(['name' => 'owner', 'email' => 'owner@test.local', 'password' => bcrypt('correct-horse')]);
    }

    private function voucher(): Voucher
    {
        return Voucher::create(['name' => 'Promo', 'code' => 'PROMO10', 'amount' => 10000, 'status' => 80]);
    }

    public function test_admin_can_log_in_with_the_right_password(): void
    {
        $this->admin();

        $this->post('/panel/go-login', ['name' => 'owner', 'password' => 'correct-horse'])
            ->assertRedirect(route('panel.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_login_is_locked_after_five_wrong_attempts(): void
    {
        $this->admin();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/panel/go-login', ['name' => 'owner', 'password' => 'wrong-password'])
                ->assertRedirect(route('login'));
        }

        // Even the right password is refused while locked, so guessing cannot continue.
        $this->post('/panel/go-login', ['name' => 'owner', 'password' => 'correct-horse'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_logout_only_works_as_post_and_ends_the_session(): void
    {
        $this->actingAs($this->admin());

        $this->get('/panel/log-out')->assertStatus(405);
        $this->assertAuthenticated();

        $this->post('/panel/log-out')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/panel/dashboard')->assertRedirect(route('login'));
    }

    public function test_admin_layout_logs_out_with_a_csrf_protected_form(): void
    {
        $this->actingAs($this->admin());

        $this->get('/panel/dashboard')->assertOk()
            ->assertSee('method="POST" action="' . route('logOut') . '"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_a_public_email_signup_cannot_inject_html_into_the_admin_panel(): void
    {
        // A quoted local part is a valid address, so validation alone lets markup through.
        $this->post('/send-email', ['email' => '"<img src=x onerror=alert(1)>"@example.com'])
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($this->admin())
            ->get('/panel/customer-email/data', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $this->assertStringNotContainsString('<img', $response->json('data.0.email'));
    }

    public function test_email_signup_is_rate_limited_and_so_are_shipping_lookups(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/send-email', ['email' => "a$i@example.com"])->assertRedirect();
        }
        $this->post('/send-email', ['email' => 'a9@example.com'])->assertStatus(429);

        $middleware = app('router')->getRoutes()->getByName('getCourier')->gatherMiddleware();
        $this->assertContains('throttle:courier', $middleware);
    }

    public function test_a_voucher_can_only_be_spent_once(): void
    {
        $voucher = $this->voucher();

        $this->postJson('/used-voucher', ['code' => 'PROMO10'])->assertExactJson(['success' => true]);
        $this->postJson('/used-voucher', ['code' => 'PROMO10'])->assertExactJson(['success' => false]);
        $this->assertSame(99, $voucher->fresh()->status);
    }

    public function test_unknown_voucher_code_is_rejected_and_changes_nothing(): void
    {
        $voucher = $this->voucher();

        $this->postJson('/used-voucher', ['code' => 'NOPE'])->assertExactJson(['success' => false]);
        $this->assertSame(80, $voucher->fresh()->status);
    }

    public function test_voucher_guessing_is_rate_limited(): void
    {
        $this->voucher();

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/check-voucher', ['code' => 'GUESS' . $i])->assertOk();
        }
        $this->postJson('/check-voucher', ['code' => 'PROMO10'])->assertStatus(429);
    }

    public function test_voucher_limit_does_not_lock_the_admin_login(): void
    {
        $this->admin();

        for ($i = 0; $i < 21; $i++) {
            $this->postJson('/check-voucher', ['code' => 'X' . $i]);
        }

        $this->post('/panel/go-login', ['name' => 'owner', 'password' => 'correct-horse'])
            ->assertRedirect(route('panel.dashboard'));
    }
}
