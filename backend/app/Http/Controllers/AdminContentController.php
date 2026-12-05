<?php

namespace App\Http\Controllers;

use App\Enums\PublicCacheTag;
use App\Services\PublicCacheInvalidator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminContentController extends Controller
{
    /**
     * Valid moderation status transitions for visitor reviews.
     *
     * Pending reviews can be published (approved) or rejected.
     * Published and rejected reviews can be archived.
     * Archived reviews can later be published (approved) or rejected.
     *
     * @var array<string, list<string>>
     */
    private const REVIEW_STATUS_TRANSITIONS = [
        'pending' => ['approved', 'rejected'],
        'approved' => ['archived'],
        'rejected' => ['archived'],
        'archived' => ['approved', 'rejected'],
    ];

    public function __construct(
        private readonly PublicCacheInvalidator $publicCacheInvalidator,
    ) {}

    public function catalogs(): JsonResponse
    {
        return $this->collection(DB::table('catalogs')->orderBy('sort_order')->orderBy('id')->get());
    }

    public function createCatalog(Request $request): JsonResponse
    {
        $validated = $request->validate($this->catalogRules());
        $image = $validated['image'] ?? null;
        unset($validated['image']);
        $imagePath = $image instanceof UploadedFile ? $this->storeCatalogImage($image) : null;

        if ($imagePath !== null) {
            $validated['image_path'] = $this->mediaUrl($imagePath);
        }

        try {
            $id = DB::table('catalogs')->insertGetId([
                ...$validated,
                'created_by' => $request->user()->getAuthIdentifier(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                $this->mediaDisk()->delete($imagePath);
            }

            throw $exception;
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Catalogs]);

        return $this->record(DB::table('catalogs')->where('id', $id)->first(), 201);
    }

    public function updateCatalog(Request $request, int $id): JsonResponse
    {
        $record = DB::table('catalogs')->where('id', $id)->first();
        abort_if($record === null, 404);

        $validated = $request->validate($this->catalogRules(true));
        $image = $validated['image'] ?? null;
        unset($validated['image']);
        $newImagePath = $image instanceof UploadedFile
            ? $this->storeCatalogImage($image)
            : null;

        if ($newImagePath !== null) {
            $validated['image_path'] = $this->mediaUrl($newImagePath);
        }

        try {
            DB::table('catalogs')->where('id', $id)->update($validated);
        } catch (\Throwable $exception) {
            if ($newImagePath !== null) {
                $this->mediaDisk()->delete($newImagePath);
            }

            throw $exception;
        }

        if ($newImagePath !== null && is_string($record->image_path)) {
            $this->deleteCatalogImage($record->image_path);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Catalogs]);

        return $this->record(DB::table('catalogs')->where('id', $id)->first());
    }

    public function deleteCatalog(int $id): JsonResponse
    {
        $record = DB::table('catalogs')->where('id', $id)->first();
        abort_if($record === null, 404);
        DB::table('catalogs')->where('id', $id)->delete();
        if (is_string($record->image_path)) {
            $this->deleteCatalogImage($record->image_path);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Catalogs]);

        return $this->deleted();
    }

    public function promotionsEvents(): JsonResponse
    {
        return $this->collection(
            DB::table('promos_events')->orderBy('sort_order')->orderBy('id')->get(),
        );
    }

    public function createPromotionEvent(Request $request): JsonResponse
    {
        $validated = $request->validate($this->promotionEventRules());
        $image = $validated['image'] ?? null;
        unset($validated['image']);
        $imagePath = $image instanceof UploadedFile ? $this->storePromotionEventImage($image) : null;

        if ($imagePath !== null) {
            $validated['banner_image'] = $this->mediaUrl($imagePath);
        }

        try {
            $id = DB::table('promos_events')->insertGetId([
                ...$validated,
                'created_by' => $request->user()->getAuthIdentifier(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                $this->mediaDisk()->delete($imagePath);
            }

            throw $exception;
        }

        $tag = PublicCacheTag::forPromoEventType($validated['type'] ?? null);
        $this->publicCacheInvalidator->invalidateTags(
            $tag !== null
                ? [$tag]
                : [PublicCacheTag::Promotions, PublicCacheTag::Events, PublicCacheTag::Partners],
        );

        return $this->record(DB::table('promos_events')->where('id', $id)->first(), 201);
    }

    public function updatePromotionEvent(Request $request, int $id): JsonResponse
    {
        $record = DB::table('promos_events')->where('id', $id)->first();
        abort_if($record === null, 404);

        $validated = $request->validate($this->promotionEventRules(true));
        $image = $validated['image'] ?? null;
        unset($validated['image']);
        $newImagePath = $image instanceof UploadedFile
            ? $this->storePromotionEventImage($image)
            : null;

        if ($newImagePath !== null) {
            $validated['banner_image'] = $this->mediaUrl($newImagePath);
        }

        try {
            DB::table('promos_events')->where('id', $id)->update($validated);
        } catch (\Throwable $exception) {
            if ($newImagePath !== null) {
                $this->mediaDisk()->delete($newImagePath);
            }

            throw $exception;
        }

        if ($newImagePath !== null && is_string($record->banner_image)) {
            $this->deletePromotionEventImage($record->banner_image);
        }

        $tags = array_values(array_filter([
            PublicCacheTag::forPromoEventType(is_string($record->type) ? $record->type : null),
            PublicCacheTag::forPromoEventType(isset($validated['type']) && is_string($validated['type']) ? $validated['type'] : null),
        ]));
        $this->publicCacheInvalidator->invalidateTags(
            $tags !== []
                ? $tags
                : [PublicCacheTag::Promotions, PublicCacheTag::Events, PublicCacheTag::Partners],
        );

        return $this->record(DB::table('promos_events')->where('id', $id)->first());
    }

    public function deletePromotionEvent(int $id): JsonResponse
    {
        $record = DB::table('promos_events')->where('id', $id)->first();
        abort_if($record === null, 404);
        DB::table('promos_events')->where('id', $id)->delete();
        if (is_string($record->banner_image)) {
            $this->deletePromotionEventImage($record->banner_image);
        }

        $tag = PublicCacheTag::forPromoEventType(is_string($record->type) ? $record->type : null);
        $this->publicCacheInvalidator->invalidateTags(
            $tag !== null
                ? [$tag]
                : [PublicCacheTag::Promotions, PublicCacheTag::Events, PublicCacheTag::Partners],
        );

        return $this->deleted();
    }

    public function partnerDescription(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => DB::table('company_profiles')->orderBy('id')->value('sponsors_description'),
        ]);
    }

    public function updatePartnerDescription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:1000'],
        ]);
        $profileId = DB::table('company_profiles')->orderBy('id')->value('id');
        $changes = [
            'sponsors_description' => $validated['description'],
            'updated_by' => $request->user()->getAuthIdentifier(),
            'updated_at' => now(),
        ];

        if ($profileId === null) {
            DB::table('company_profiles')->insert([
                ...$changes,
                'name' => 'Galaxy Waterpark',
            ]);
        } else {
            DB::table('company_profiles')->where('id', $profileId)->update($changes);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Partners]);

        return $this->partnerDescription();
    }

    public function schedule(): JsonResponse
    {
        $profile = DB::table('company_profiles')->orderBy('id')->first();

        return $profile === null
            ? response()->json(['success' => true, 'data' => null])
            : $this->record($profile);
    }

    public function profile(): JsonResponse
    {
        $profile = DB::table('company_profiles')->orderBy('id')->first();

        return $profile === null
            ? response()->json(['success' => true, 'data' => null])
            : $this->record($profile);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $profileId = DB::table('company_profiles')->orderBy('id')->value('id');
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'present', 'nullable', 'string', 'max:10000'],
            'whatsapp_number' => ['sometimes', 'present', 'nullable', 'string', 'max:30'],
            'image' => ['sometimes', 'required', ...$this->imageRules()],
        ]);

        $image = $validated['image'] ?? null;
        unset($validated['image']);

        $newImagePath = $image instanceof UploadedFile
            ? $this->storeProfileImage($image)
            : null;

        if ($newImagePath !== null) {
            $validated['image_path'] = $this->mediaUrl($newImagePath);
        }

        if ($validated === []) {
            return response()->json([
                'success' => false,
                'message' => 'At least one profile field must be provided.',
            ], 422);
        }

        $validated['updated_by'] = $request->user()->getAuthIdentifier();
        $validated['updated_at'] = now();

        $oldImagePath = $profileId !== null
            ? DB::table('company_profiles')->where('id', $profileId)->value('image_path')
            : null;

        try {
            if ($profileId === null) {
                DB::table('company_profiles')->insert([
                    'name' => $validated['name'] ?? 'Galaxy Waterpark',
                    ...$validated,
                ]);
            } else {
                DB::table('company_profiles')->where('id', $profileId)->update($validated);
            }
        } catch (\Throwable $exception) {
            if ($newImagePath !== null) {
                $this->mediaDisk()->delete($newImagePath);
            }

            throw $exception;
        }

        if (
            $newImagePath !== null
            && is_string($oldImagePath)
            && $oldImagePath !== ($validated['image_path'] ?? null)
        ) {
            $this->deleteProfileImage($oldImagePath);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Profile]);

        return $this->profile();
    }

    public function updateSchedule(Request $request): JsonResponse
    {
        $profileId = DB::table('company_profiles')->orderBy('id')->value('id');
        $isInitialSetup = $profileId === null;
        $validated = $request->validate([
            'company_name' => $isInitialSetup ? ['sometimes', 'string', 'max:255'] : ['prohibited'],
            'operating_hours' => ['sometimes', 'present', 'nullable', 'string', 'max:5000'],
            'holiday_info' => ['sometimes', 'present', 'nullable', 'string', 'max:5000'],
        ]);

        unset($validated['company_name']);
        if ($validated === []) {
            return response()->json([
                'success' => false,
                'message' => 'At least one schedule field must be provided.',
            ], 422);
        }

        $validated['updated_by'] = $request->user()->getAuthIdentifier();
        $validated['updated_at'] = now();

        if ($isInitialSetup) {
            DB::table('company_profiles')->insert([
                ...$validated,
                'name' => $request->input('company_name', 'Galaxy Waterpark'),
            ]);
        } else {
            DB::table('company_profiles')->where('id', $profileId)->update($validated);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Schedule]);

        return $this->schedule();
    }

    public function tickets(): JsonResponse
    {
        return $this->collection(DB::table('ticket_prices')->orderBy('id')->get());
    }

    public function updateTicket(Request $request, int $id): JsonResponse
    {
        $ticket = DB::table('ticket_prices')->where('id', $id)->first();
        abort_if($ticket === null, 404);

        $validated = $request->validate([
            'category_name' => ['sometimes', 'required', 'string', 'max:255'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'weekday_price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'weekend_price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99'],
            'age_min' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'age_max' => ['sometimes', 'present', 'nullable', 'integer', 'min:0', 'max:120'],
            'description' => ['sometimes', 'present', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ]);

        if (array_key_exists('age_min', $validated) || array_key_exists('age_max', $validated)) {
            $ageMin = $validated['age_min'] ?? $ticket->age_min;
            $ageMax = array_key_exists('age_max', $validated)
                ? $validated['age_max']
                : $ticket->age_max;

            if (($ageMax !== null && $ageMin === null) || ($ageMin !== null && $ageMax !== null && $ageMax < $ageMin)) {
                throw ValidationException::withMessages([
                    'age_max' => 'The age range must have a minimum age and the maximum age cannot be lower.',
                ]);
            }
        }

        if ($validated === []) {
            return response()->json([
                'success' => false,
                'message' => 'At least one ticket field must be provided.',
            ], 422);
        }

        if (! array_key_exists('price', $validated) && array_key_exists('weekday_price', $validated)) {
            $validated['price'] = $validated['weekday_price'];
        }

        DB::table('ticket_prices')->where('id', $id)->update([
            ...$validated,
            'updated_by' => $request->user()->getAuthIdentifier(),
        ]);

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Tickets]);

        return $this->record(DB::table('ticket_prices')->where('id', $id)->first());
    }

    public function gallery(): JsonResponse
    {
        return $this->collection(DB::table('galleries')->orderBy('sort_order')->orderBy('id')->get());
    }

    public function createGalleryItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', ...$this->imageRules()],
            ...$this->galleryMetadataRules(),
        ]);
        $path = $this->storeGalleryImage($validated['image']);
        unset($validated['image']);

        try {
            $id = DB::table('galleries')->insertGetId([
                ...$validated,
                'image_path' => $this->mediaUrl($path),
                'uploaded_by' => $request->user()->getAuthIdentifier(),
                'uploaded_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $this->mediaDisk()->delete($path);

            throw $exception;
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Gallery]);

        return $this->record(DB::table('galleries')->where('id', $id)->first(), 201);
    }

    public function updateGalleryItem(Request $request, int $id): JsonResponse
    {
        $record = DB::table('galleries')->where('id', $id)->first();
        abort_if($record === null, 404);

        $validated = $request->validate([
            'image' => ['sometimes', 'required', ...$this->imageRules()],
            ...$this->galleryMetadataRules(true),
        ]);
        $newPath = null;
        if (isset($validated['image'])) {
            $newPath = $this->storeGalleryImage($validated['image']);
            $validated['image_path'] = $this->mediaUrl($newPath);
        }
        unset($validated['image']);

        try {
            if ($validated !== []) {
                DB::table('galleries')->where('id', $id)->update($validated);
            }
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                $this->mediaDisk()->delete($newPath);
            }

            throw $exception;
        }

        if ($newPath !== null && is_string($record->image_path)) {
            $this->deleteGalleryImage($record->image_path);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Gallery]);

        return $this->record(DB::table('galleries')->where('id', $id)->first());
    }

    public function deleteGalleryItem(int $id): JsonResponse
    {
        $record = DB::table('galleries')->where('id', $id)->first();
        abort_if($record === null, 404);

        DB::table('galleries')->where('id', $id)->delete();
        if (is_string($record->image_path)) {
            $this->deleteGalleryImage($record->image_path);
        }

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Gallery]);

        return $this->deleted();
    }

    public function reviews(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'in:pending,approved,rejected,archived,all'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $statusFilter = $validated['status'] ?? null;
        $search = isset($validated['search']) ? trim($validated['search']) : '';
        $perPage = (int) ($validated['per_page'] ?? 20);
        $requestedPage = (int) ($validated['page'] ?? 1);

        $statusRows = DB::table('reviews')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = [
            'pending' => (int) ($statusRows['pending'] ?? 0),
            'approved' => (int) ($statusRows['approved'] ?? 0),
            'rejected' => (int) ($statusRows['rejected'] ?? 0),
            'archived' => (int) ($statusRows['archived'] ?? 0),
            'total' => (int) $statusRows->sum(),
        ];

        $query = DB::table('reviews')
            ->select('id', 'reviewer_name', 'reviewer_email', 'rating', 'comment_text', 'status', 'moderated_by', 'created_at', 'updated_at');

        if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], Str::lower($search));
            $pattern = '%'.$escaped.'%';
            $query->where(function ($subQuery) use ($pattern): void {
                $subQuery->whereRaw("LOWER(reviewer_name) LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("LOWER(comment_text) LIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($requestedPage, $lastPage);

        $items = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'counts' => $counts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => $lastPage,
                ],
            ],
        ]);
    }

    public function updateReviewStatus(Request $request, int $id): JsonResponse
    {
        $record = DB::table('reviews')->where('id', $id)->first();
        abort_if($record === null, 404);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:approved,rejected,archived'],
        ]);

        $currentStatus = (string) $record->status;
        $targetStatus = (string) $validated['status'];

        if ($currentStatus === $targetStatus) {
            return $this->record($record);
        }

        $allowedTargets = self::REVIEW_STATUS_TRANSITIONS[$currentStatus] ?? [];
        if (! in_array($targetStatus, $allowedTargets, true)) {
            throw ValidationException::withMessages([
                'status' => "Review with status '{$currentStatus}' cannot transition to '{$targetStatus}'.",
            ]);
        }

        DB::table('reviews')->where('id', $id)->update([
            'status' => $targetStatus,
            'moderated_by' => $request->user()->getAuthIdentifier(),
            'updated_at' => now(),
        ]);

        $this->publicCacheInvalidator->invalidateTags([PublicCacheTag::Reviews]);

        return $this->record(DB::table('reviews')->where('id', $id)->first());
    }

    private function catalogRules(bool $partial = false): array
    {
        return [
            'title' => $this->fieldRules($partial, 'required', 'string', 'max:100'),
            'type' => $this->fieldRules($partial, 'required', 'in:wahana,fasilitas,hydrotherapy'),
            'description' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:10000'),
            'image' => ['sometimes', 'required', ...$this->imageRules()],
            'image_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'height_requirement' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:5000'),
            'price' => $this->fieldRules($partial, 'present', 'nullable', 'numeric', 'min:0', 'max:9999999999.99'),
            'duration_minutes' => $this->fieldRules($partial, 'present', 'nullable', 'integer', 'min:1', 'max:65535'),
            'is_featured' => $this->fieldRules($partial, 'required', 'boolean'),
            'is_active' => $this->fieldRules($partial, 'required', 'boolean'),
            'sort_order' => $this->fieldRules($partial, 'required', 'integer', 'min:0', 'max:4294967295'),
        ];
    }

    private function promotionEventRules(bool $partial = false): array
    {
        return [
            'title' => $this->fieldRules($partial, 'required', 'string', 'max:100'),
            'type' => $this->fieldRules($partial, 'required', 'in:promo,event,sponsor'),
            'description' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:10000'),
            'image' => ['sometimes', 'required', ...$this->imageRules()],
            'banner_image' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:255'),
            'start_date' => $this->fieldRules($partial, 'present', 'nullable', 'date'),
            'end_date' => $this->fieldRules($partial, 'present', 'nullable', 'date', 'after_or_equal:start_date'),
            'terms' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:10000'),
            'website_url' => $this->fieldRules($partial, 'present', 'nullable', 'url', 'max:255'),
            'is_active' => $this->fieldRules($partial, 'required', 'boolean'),
            'sort_order' => $this->fieldRules($partial, 'required', 'integer', 'min:0', 'max:4294967295'),
        ];
    }

    private function galleryMetadataRules(bool $partial = false): array
    {
        return [
            'title' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:100'),
            'caption' => $this->fieldRules($partial, 'present', 'nullable', 'string', 'max:255'),
            'category' => $this->fieldRules($partial, 'required', 'string', 'max:50'),
            'is_active' => $this->fieldRules($partial, 'required', 'boolean'),
            'sort_order' => $this->fieldRules($partial, 'required', 'integer', 'min:0', 'max:4294967295'),
        ];
    }

    /**
     * Admin uploads are composed and compressed to WebP in the browser, so the
     * API only accepts decodable WebP files up to the configured upper ceiling
     * (`MEDIA_MAX_UPLOAD_KB`, default 50 MB).
     *
     * @return list<string>
     */
    private function imageRules(): array
    {
        $rules = ['file', 'image', 'mimes:webp', 'mimetypes:image/webp'];
        $maxUploadKb = (int) config('filesystems.media_max_upload_kb', 51200);
        if ($maxUploadKb > 0) {
            $rules[] = 'max:'.$maxUploadKb;
        }

        return $rules;
    }

    private function fieldRules(bool $partial, string ...$rules): array
    {
        return $partial ? ['sometimes', ...$rules] : $rules;
    }

    private function mediaDiskName(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }

    private function mediaDisk(): Filesystem
    {
        return Storage::disk($this->mediaDiskName());
    }

    private function mediaUrl(string $path): string
    {
        return $this->mediaDisk()->url($path);
    }

    private function storeMediaImage(UploadedFile $image, string $folder, string $errorMessage): string
    {
        $path = $image->store($folder, $this->mediaDiskName());
        if ($path === false) {
            throw new \RuntimeException($errorMessage);
        }

        return $path;
    }

    private function storeGalleryImage(UploadedFile $image): string
    {
        return $this->storeMediaImage($image, 'gallery', 'The gallery image could not be stored.');
    }

    private function storeCatalogImage(UploadedFile $image): string
    {
        return $this->storeMediaImage($image, 'catalog', 'The catalog image could not be stored.');
    }

    private function storePromotionEventImage(UploadedFile $image): string
    {
        return $this->storeMediaImage($image, 'promos-events', 'The promotion or event image could not be stored.');
    }

    private function storeProfileImage(UploadedFile $image): string
    {
        return $this->storeMediaImage($image, 'public-information', 'The profile image could not be stored.');
    }

    private function deleteCatalogImage(string $imageUrl): void
    {
        $this->deleteMediaImage($imageUrl, 'catalog');
    }

    private function deleteGalleryImage(string $imageUrl): void
    {
        $this->deleteMediaImage($imageUrl, 'gallery');
    }

    private function deletePromotionEventImage(string $imageUrl): void
    {
        $this->deleteMediaImage($imageUrl, 'promos-events');
    }

    private function deleteProfileImage(string $imageUrl): void
    {
        $this->deleteMediaImage($imageUrl, 'public-information');
    }

    private function deleteMediaImage(string $imageUrl, string $folder): void
    {
        $relativePath = $this->resolveManagedMediaPath($imageUrl, $folder);
        if ($relativePath !== null) {
            $this->mediaDisk()->delete($relativePath);
        }
    }

    private function resolveManagedMediaPath(string $imageUrl, string $folder): ?string
    {
        $prefix = trim($folder, '/').'/';

        $diskBaseUrl = rtrim($this->mediaDisk()->url(''), '/');
        if ($diskBaseUrl !== '' && Str::startsWith($imageUrl, $diskBaseUrl.'/')) {
            $candidate = ltrim(Str::after($imageUrl, $diskBaseUrl.'/'), '/');
            if (Str::startsWith($candidate, $prefix) && ! str_contains($candidate, '..')) {
                return $candidate;
            }
        }

        $urlPath = parse_url($imageUrl, PHP_URL_PATH);
        if (! is_string($urlPath)) {
            return null;
        }

        if (Str::startsWith($urlPath, '/storage/'.$prefix)) {
            $candidate = Str::after($urlPath, '/storage/');

            return str_contains($candidate, '..') ? null : $candidate;
        }

        $bucket = trim((string) config('filesystems.disks.'.$this->mediaDiskName().'.bucket', ''), '/');
        if ($bucket !== '' && Str::startsWith($urlPath, '/'.$bucket.'/'.$prefix)) {
            $candidate = Str::after($urlPath, '/'.$bucket.'/');

            return str_contains($candidate, '..') ? null : $candidate;
        }

        if (Str::startsWith($urlPath, '/'.$prefix)) {
            $candidate = ltrim($urlPath, '/');

            return str_contains($candidate, '..') ? null : $candidate;
        }

        return null;
    }

    private function collection(iterable $records): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $records]);
    }

    private function record(?object $record, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $record], $status);
    }

    private function deleted(): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Content deleted successfully.']);
    }
}
