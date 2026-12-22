<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileRule implements Rule
{
    /**
     * @var string|null
     */
    protected $ip;

    /**
     * @param string|null $ip
     */
    public function __construct(?string $ip = null)
    {
        $this->ip = $ip;
    }

    /**
     * Determine if the Cloudflare Turnstile token is valid.
     *
     * @param string $attribute
     * @param mixed $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }

        $secret = config('services.turnstile.secret_key');
        if (empty($secret)) {
            Log::error('Cloudflare Turnstile aktif tetapi TURNSTILE_SECRET_KEY belum dikonfigurasi.');
            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $value,
        ];

        if ($this->ip && filter_var($this->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $payload['remoteip'] = $this->ip;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post(config('services.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'), $payload);

            if (!$response->successful()) {
                Log::warning('Cloudflare Turnstile siteverify HTTP error.', [
                    'status' => $response->status(),
                ]);
                return false;
            }

            $success = (bool) $response->json('success', false);
            if (!$success) {
                Log::info('Cloudflare Turnstile verification failed.', [
                    'error-codes' => $response->json('error-codes', []),
                ]);
            }

            return $success;
        } catch (\Throwable $e) {
            Log::warning('Cloudflare Turnstile verification exception.', [
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Verifikasi keamanan Cloudflare Turnstile gagal. Silakan coba lagi.';
    }
}
