<?php

namespace Tests\Feature;

use App\Enums\PublicCacheTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicCacheRevalidationTest extends TestCase
{
    use RefreshDatabase;

    private function actAsAdmin(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);

        Sanctum::actingAs($admin, ['admin:dashboard']);

        return $admin;
    }

    private function enableRevalidationWebhook(array $warmPaths = ['/']): void
    {
        config([
            'services.frontend_revalidation.url' => 'https://frontend.test',
            'services.frontend_revalidation.secret' => 'test-shared-secret',
            'services.frontend_revalidation.timeout' => 5,
        ]);

        Http::fake([
            'https://frontend.test/api/revalidate' => Http::response([
                'revalidated' => true,
                'warmPaths' => $warmPaths,
            ], 200),
            'https://frontend.test/*' => Http::response('ok', 200),
            'https://frontend.test' => Http::response('ok', 200),
        ]);
    }

    public function test_admin_create_edit_and_delete_mutations_trigger_secret_webhook_and_warm_paths(): void
    {
        $this->actAsAdmin();
        $this->enableRevalidationWebhook(['/katalog', '/katalog/family']);

        // Create catalog
        $created = $this->postJson('/admin/catalogs', [
            'title' => 'Kolam Baru',
            'type' => 'wahana',
            'description' => 'Deskripsi',
            'height_requirement' => null,
            'price' => null,
            'duration_minutes' => null,
            'is_featured' => true,
            'is_active' => true,
            'sort_order' => 1,
        ])->assertCreated();

        $id = $created->json('data.id');

        // Edit catalog
        $this->patchJson("/admin/catalogs/{$id}", [
            'title' => 'Kolam Diperbarui',
        ])->assertOk();

        // Delete catalog
        $this->deleteJson("/admin/catalogs/{$id}")->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://frontend.test/api/revalidate'
                && $request->hasHeader('X-Revalidate-Secret', 'test-shared-secret')
                && ($request['tags'] ?? null) === [PublicCacheTag::Catalogs->value];
        });

        Http::assertSentCount(9); // 3x (1 POST /api/revalidate + 2 warm GETs)
    }

    public function test_promo_event_type_change_invalidates_both_old_and_new_tags(): void
    {
        $this->actAsAdmin();
        $this->enableRevalidationWebhook(['/', '/promo', '/event']);

        $created = $this->postJson('/admin/promos-events', [
            'title' => 'Promo Awal',
            'type' => 'promo',
            'description' => 'Detail',
            'banner_image' => null,
            'terms' => null,
            'website_url' => null,
            'start_date' => null,
            'end_date' => null,
            'is_active' => true,
            'sort_order' => 1,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->patchJson("/admin/promos-events/{$id}", [
            'type' => 'event',
        ])->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://frontend.test/api/revalidate'
                && ($request['tags'] ?? null) === [PublicCacheTag::Promotions->value, PublicCacheTag::Events->value];
        });
    }

    public function test_webhook_error_never_fails_committed_admin_mutation(): void
    {
        $this->actAsAdmin();

        config([
            'services.frontend_revalidation.url' => 'https://frontend.test',
            'services.frontend_revalidation.secret' => 'test-shared-secret',
            'services.frontend_revalidation.timeout' => 2,
        ]);

        Http::fake([
            'https://frontend.test/api/revalidate' => Http::response(['message' => 'Internal Error'], 500),
        ]);

        $this->patchJson('/admin/partner-description', [
            'description' => 'Deskripsi mitra baru',
        ])->assertOk()
            ->assertJsonPath('data', 'Deskripsi mitra baru');

        $this->assertSame(
            'Deskripsi mitra baru',
            DB::table('company_profiles')->orderBy('id')->value('sponsors_description'),
        );
    }

    public function test_artisan_command_revalidates_all_or_specific_tags_and_handles_unconfigured(): void
    {
        config([
            'services.frontend_revalidation.url' => '',
            'services.frontend_revalidation.secret' => '',
        ]);

        $this->artisan('public-cache:revalidate')->assertExitCode(1);
        $this->artisan('public-cache:revalidate --allow-unconfigured')->assertExitCode(0);

        $this->enableRevalidationWebhook(['/', '/galeri']);

        $this->artisan('public-cache:revalidate')->assertExitCode(0);
        Http::assertSent(fn (HttpClientRequest $request): bool => $request->url() === 'https://frontend.test/api/revalidate' && ($request['all'] ?? false) === true);

        $this->artisan('public-cache:revalidate --tag=public-gallery')->assertExitCode(0);
        Http::assertSent(fn (HttpClientRequest $request): bool => $request->url() === 'https://frontend.test/api/revalidate' && ($request['tags'] ?? null) === ['public-gallery']);

        $this->artisan('public-cache:revalidate --tag=not-a-real-tag')->assertExitCode(2);
    }
}
