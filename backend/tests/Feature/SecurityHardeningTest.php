<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_include_security_headers(): void
    {
        $response = $this->getJson('/public/tickets')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));

        $this->get('https://localhost/public/tickets', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_trusted_proxies_defaults_to_untrusted_and_honors_configured_proxy(): void
    {
        Config::set('trustedproxy.proxies', null);

        $this->getJson('/public/tickets', [
            'X-Forwarded-For' => '203.0.113.50',
        ])->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());

        Config::set('trustedproxy.proxies', '*');

        $this->getJson('/public/tickets', [
            'X-Forwarded-For' => '203.0.113.50',
            'X-Forwarded-Proto' => 'https',
        ])->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertSame('203.0.113.50', request()->ip());
    }

    public function test_media_uploads_respect_configurable_disk_and_cleanup_on_replace(): void
    {
        Config::set('filesystems.media_disk', 's3');
        Storage::fake('s3');
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]), ['admin:dashboard']);

        $first = $this->post('/admin/profile', [
            'description' => 'Profil Galaxy Waterpark',
            'image' => $this->fakeWebp('profile-1.webp'),
        ], ['Accept' => 'application/json'])->assertOk();

        $firstUrl = (string) $first->json('data.image_path');
        $firstPath = ltrim((string) parse_url($firstUrl, PHP_URL_PATH), '/');
        if (str_starts_with($firstPath, 'storage/')) {
            $firstPath = substr($firstPath, strlen('storage/'));
        }
        Storage::disk('s3')->assertExists($firstPath);

        $second = $this->post('/admin/profile', [
            'description' => 'Profil Galaxy Waterpark Terbaru',
            'image' => $this->fakeWebp('profile-2.webp'),
        ], ['Accept' => 'application/json'])->assertOk();

        $secondUrl = (string) $second->json('data.image_path');
        $secondPath = ltrim((string) parse_url($secondUrl, PHP_URL_PATH), '/');
        if (str_starts_with($secondPath, 'storage/')) {
            $secondPath = substr($secondPath, strlen('storage/'));
        }
        Storage::disk('s3')->assertMissing($firstPath);
        Storage::disk('s3')->assertExists($secondPath);
    }

    public function test_upload_ceiling_rejects_oversized_images(): void
    {
        Config::set('filesystems.media_max_upload_kb', 64);
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]), ['admin:dashboard']);

        $this->post('/admin/catalogs', [
            'title' => 'Kolam Oversize',
            'type' => 'wahana',
            'description' => 'Terlalu besar',
            'height_requirement' => null,
            'price' => null,
            'duration_minutes' => null,
            'is_featured' => '0',
            'is_active' => '1',
            'sort_order' => '0',
            'image' => $this->fakeWebp('huge.webp')->size(128),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }

    public function test_production_cors_config_parses_multiple_origins_and_excludes_localhost(): void
    {
        $previousServerEnv = $_SERVER['APP_ENV'] ?? null;
        $previousEnvEnv = $_ENV['APP_ENV'] ?? null;
        $previousPutEnv = getenv('APP_ENV');
        $previousServerOrigin = $_SERVER['CLIENT_ORIGIN'] ?? null;
        $previousEnvOrigin = $_ENV['CLIENT_ORIGIN'] ?? null;
        $previousPutOrigin = getenv('CLIENT_ORIGIN');

        try {
            $_SERVER['APP_ENV'] = 'production';
            $_ENV['APP_ENV'] = 'production';
            putenv('APP_ENV=production');

            $_SERVER['CLIENT_ORIGIN'] = 'https://galaxywaterpark.id/, https://www.galaxywaterpark.id ';
            $_ENV['CLIENT_ORIGIN'] = 'https://galaxywaterpark.id/, https://www.galaxywaterpark.id ';
            putenv('CLIENT_ORIGIN=https://galaxywaterpark.id/, https://www.galaxywaterpark.id ');

            /** @var array<string, mixed> $cors */
            $cors = require config_path('cors.php');

            $this->assertSame(
                ['https://galaxywaterpark.id', 'https://www.galaxywaterpark.id'],
                $cors['allowed_origins'],
            );
        } finally {
            if ($previousServerEnv === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $previousServerEnv;
            }
            if ($previousEnvEnv === null) {
                unset($_ENV['APP_ENV']);
            } else {
                $_ENV['APP_ENV'] = $previousEnvEnv;
            }
            putenv($previousPutEnv === false ? 'APP_ENV' : "APP_ENV={$previousPutEnv}");

            if ($previousServerOrigin === null) {
                unset($_SERVER['CLIENT_ORIGIN']);
            } else {
                $_SERVER['CLIENT_ORIGIN'] = $previousServerOrigin;
            }
            if ($previousEnvOrigin === null) {
                unset($_ENV['CLIENT_ORIGIN']);
            } else {
                $_ENV['CLIENT_ORIGIN'] = $previousEnvOrigin;
            }
            putenv($previousPutOrigin === false ? 'CLIENT_ORIGIN' : "CLIENT_ORIGIN={$previousPutOrigin}");
        }
    }

    private function fakeWebp(string $filename): UploadedFile
    {
        $image = base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==');

        return UploadedFile::fake()->createWithContent($filename, $image);
    }
}
