<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Core\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function user_login_admin()
    {
        // Pastikan role tersedia
        Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web'
        ]);

        // Membuat user
        $user = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'admin'
        ]);

        // Assign role
        $user->assignRole('admin');

        // Login
        $response = $this->post('/login', [
            'login' => 'admin',
            'password' => 'password',
        ]);

        $response->assertRedirect('/');

        $this->assertAuthenticated();
    }

    /** @test */
    public function login_berhasil_Koordinator() {
         Role::firstOrCreate([
            'name' => 'Koordinator',
            'guard_name' => 'web'
        ]);

        $user = User::create([
            'name' => 'Koordinator',
            'username' => 'koordinator',
            'email' => 'koordinator@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'koordinator'
        ]);

        $user->assignRole('Koordinator');

        $response = $this->post('/login', [
            'login' => 'koordinator',
            'password' => 'password',
        ]);
        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    /** @test */
    public function login_gagal_tidak_mengisi_form()
    {
        Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web'
        ]);

        $user = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'admin'
        ]);

        $user->assignRole('admin');

        $response = $this->post('/login', [
            'login' => '',
            'password' => '',
        ]);

        $response->assertSessionHasErrors();

        $this->assertGuest();
    }

    /** @test */
    public function halaman_login_menampilkan_widget_turnstile_saat_aktif()
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key-123',
        ]);

        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);
        $response->assertSee('class="cf-turnstile"', false);
        $response->assertSee('data-sitekey="test-site-key-123"', false);
    }

    /** @test */
    public function login_gagal_jika_turnstile_aktif_dan_token_kosong()
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $user = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'admin'
        ]);
        $user->assignRole('admin');

        $response = $this->post('/login', [
            'login' => 'admin',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    /** @test */
    public function login_gagal_jika_verifikasi_turnstile_ditolak()
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ], 200),
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $user = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'admin'
        ]);
        $user->assignRole('admin');

        $response = $this->post('/login', [
            'login' => 'admin',
            'password' => 'password',
            'cf-turnstile-response' => 'invalid-token',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    /** @test */
    public function login_berhasil_jika_verifikasi_turnstile_valid()
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ], 200),
        ]);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $user = User::create([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@test.com',
            'password' => Hash::make('password'),
            'role_aktif' => 'admin'
        ]);
        $user->assignRole('admin');

        $response = $this->post('/login', [
            'login' => 'admin',
            'password' => 'password',
            'cf-turnstile-response' => 'valid-token',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}