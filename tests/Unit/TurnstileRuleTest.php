<?php

namespace Tests\Unit;

use App\Rules\TurnstileRule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileRuleTest extends TestCase
{
    /** @test */
    public function menolak_token_kosong_tanpa_memanggil_api()
    {
        Http::fake();
        config(['services.turnstile.secret_key' => 'test-secret']);

        $rule = new TurnstileRule('203.0.113.10');

        $this->assertFalse($rule->passes('cf-turnstile-response', ''));
        $this->assertFalse($rule->passes('cf-turnstile-response', '   '));
        Http::assertNothingSent();
    }

    /** @test */
    public function menolak_jika_secret_key_belum_dikonfigurasi()
    {
        Http::fake();
        config(['services.turnstile.secret_key' => null]);

        $rule = new TurnstileRule('203.0.113.10');

        $this->assertFalse($rule->passes('cf-turnstile-response', 'some-token'));
        Http::assertNothingSent();
    }

    /** @test */
    public function menerima_jika_cloudflare_mengembalikan_success_true_dan_kirim_public_ip()
    {
        config(['services.turnstile.secret_key' => 'test-secret']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ], 200),
        ]);

        $rule = new TurnstileRule('203.0.113.10');

        $this->assertTrue($rule->passes('cf-turnstile-response', 'valid-token'));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
                && $request['secret'] === 'test-secret'
                && $request['response'] === 'valid-token'
                && $request['remoteip'] === '203.0.113.10';
        });
    }

    /** @test */
    public function tidak_mengirim_remoteip_jika_ip_private_proxy()
    {
        config(['services.turnstile.secret_key' => 'test-secret']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ], 200),
        ]);

        $rule = new TurnstileRule('192.168.6.254');

        $this->assertTrue($rule->passes('cf-turnstile-response', 'valid-token'));

        Http::assertSent(function (Request $request) {
            return $request['secret'] === 'test-secret'
                && $request['response'] === 'valid-token'
                && !isset($request['remoteip']);
        });
    }

    /** @test */
    public function menolak_jika_cloudflare_mengembalikan_success_false()
    {
        config(['services.turnstile.secret_key' => 'test-secret']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ], 200),
        ]);

        $rule = new TurnstileRule('203.0.113.10');

        $this->assertFalse($rule->passes('cf-turnstile-response', 'bad-token'));
    }

    /** @test */
    public function menolak_jika_api_cloudflare_error_http()
    {
        config(['services.turnstile.secret_key' => 'test-secret']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([], 500),
        ]);

        $rule = new TurnstileRule('203.0.113.10');

        $this->assertFalse($rule->passes('cf-turnstile-response', 'valid-token'));
    }
}
