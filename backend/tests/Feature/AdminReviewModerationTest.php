<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_review_routes_require_admin_authorization(): void
    {
        $this->getJson('/admin/reviews')->assertUnauthorized();
        $this->patchJson('/admin/reviews/1', ['status' => 'approved'])->assertUnauthorized();

        $nonAdmin = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($nonAdmin, ['admin:dashboard']);

        $this->getJson('/admin/reviews')->assertForbidden();
        $this->patchJson('/admin/reviews/1', ['status' => 'approved'])->assertForbidden();
    }

    public function test_admin_can_moderate_archive_and_restore_reviews(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin, ['admin:dashboard']);

        // 1. Visitor submits a review (including half-star rating) -> starts as pending and is hidden from public
        $submitted = $this->postJson('/public/reviews', [
            'reviewer_name' => 'Raka Pratama',
            'rating' => 4.5,
            'comment_text' => 'Kolam ombaknya bersih dan petugas ramah!',
        ])->assertCreated();

        $reviewId = $submitted->json('data.id');

        // Another pending review rejected directly
        $rejectedReview = $this->postJson('/public/reviews', [
            'reviewer_name' => 'Spammer',
            'rating' => 0.5,
            'comment_text' => 'Tidak relevan.',
        ])->assertCreated();
        $rejectedId = $rejectedReview->json('data.id');

        $this->patchJson("/admin/reviews/{$rejectedId}", ['status' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.moderated_by', $admin->id);

        $this->getJson('/public/reviews')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total_approved', 0);

        // 2. Admin approves (publishes) the pending review -> visible publicly
        $this->patchJson("/admin/reviews/{$reviewId}", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.moderated_by', $admin->id);

        $publicAfterApprove = $this->getJson('/public/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reviewer_name', 'Raka Pratama')
            ->assertJsonPath('meta.total_approved', 1);
        $this->assertEquals(4.5, (float) $publicAfterApprove->json('data.0.rating'));
        $this->assertEquals(4.5, $publicAfterApprove->json('meta.average_rating'));

        // 3. Admin archives the published review -> removed from public immediately
        $this->patchJson("/admin/reviews/{$reviewId}", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.moderated_by', $admin->id);

        $this->getJson('/public/reviews')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total_approved', 0);

        // 4. Admin can reject an archived review
        $this->patchJson("/admin/reviews/{$reviewId}", ['status' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        // 5. Admin can archive a rejected review
        $this->patchJson("/admin/reviews/{$reviewId}", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        // 6. Admin can re-publish an archived review -> visible publicly again
        $this->patchJson("/admin/reviews/{$reviewId}", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->getJson('/public/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total_approved', 1);
    }

    public function test_invalid_review_status_transitions_are_rejected(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin, ['admin:dashboard']);

        $pendingId = DB::table('reviews')->insertGetId([
            'reviewer_name' => 'Pending User',
            'rating' => 4,
            'comment_text' => 'Masih menunggu moderasi.',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pending cannot be archived directly
        $this->patchJson("/admin/reviews/{$pendingId}", ['status' => 'archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        // Approve first
        $this->patchJson("/admin/reviews/{$pendingId}", ['status' => 'approved'])
            ->assertOk();

        // Published cannot be directly rejected (must archive first) or reverted to pending
        $this->patchJson("/admin/reviews/{$pendingId}", ['status' => 'rejected'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->patchJson("/admin/reviews/{$pendingId}", ['status' => 'pending'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        // Idempotent update to same status succeeds
        $this->patchJson("/admin/reviews/{$pendingId}", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Missing review returns 404
        $this->patchJson('/admin/reviews/999999', ['status' => 'archived'])
            ->assertNotFound();
    }

    public function test_admin_reviews_endpoint_supports_status_filters_search_pagination_and_counts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin, ['admin:dashboard']);

        $baseTime = now()->subHours(50);
        for ($i = 1; $i <= 25; $i++) {
            DB::table('reviews')->insert([
                'reviewer_name' => "Pengunjung Approved {$i}",
                'rating' => ($i % 5) + 1,
                'comment_text' => "Komentar sangat seru ke-{$i}.",
                'status' => 'approved',
                'created_at' => $baseTime->copy()->addMinutes($i),
                'updated_at' => $baseTime->copy()->addMinutes($i),
            ]);
        }

        DB::table('reviews')->insert([
            [
                'reviewer_name' => 'Siti Pending',
                'rating' => 5,
                'comment_text' => 'Kolam anak bagus sekali.',
                'status' => 'pending',
                'created_at' => now()->subMinutes(10),
                'updated_at' => now()->subMinutes(10),
            ],
            [
                'reviewer_name' => 'Spam Rejected',
                'rating' => 1,
                'comment_text' => 'Promo judi tidak relevan.',
                'status' => 'rejected',
                'created_at' => now()->subMinutes(5),
                'updated_at' => now()->subMinutes(5),
            ],
            [
                'reviewer_name' => 'Arsip Lama',
                'rating' => 4,
                'comment_text' => 'Ulasan lama yang diarsipkan.',
                'status' => 'archived',
                'created_at' => now()->subMinutes(2),
                'updated_at' => now()->subMinutes(2),
            ],
        ]);

        // Status counts and pagination for approved tab
        $this->getJson('/admin/reviews?status=approved&page=1&per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data.items')
            ->assertJsonPath('data.items.0.reviewer_name', 'Pengunjung Approved 25')
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.counts.approved', 25)
            ->assertJsonPath('data.counts.rejected', 1)
            ->assertJsonPath('data.counts.archived', 1)
            ->assertJsonPath('data.counts.total', 28)
            ->assertJsonPath('data.pagination.page', 1)
            ->assertJsonPath('data.pagination.last_page', 3)
            ->assertJsonPath('data.pagination.total', 25);

        // Out-of-range page clamps cleanly to last_page
        $this->getJson('/admin/reviews?status=approved&page=99&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.page', 3)
            ->assertJsonCount(5, 'data.items');

        // Archived tab filter
        $this->getJson('/admin/reviews?status=archived')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.reviewer_name', 'Arsip Lama');

        // Search filter (case-insensitive)
        $this->getJson('/admin/reviews?status=approved&search=approved%2024')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.reviewer_name', 'Pengunjung Approved 24');
    }
}
