<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const STATIC_IMAGE_MAP = [
        '/images/figma/landing/partner-academy.png' => '/images/figma/landing/partner-academy.webp',
        '/images/figma/gallery/lazy-river.png' => '/images/figma/gallery/lazy-river.webp',
        '/images/figma/gallery/water-arch.png' => '/images/figma/gallery/water-arch.webp',
        '/images/figma/gallery/children-pool.png' => '/images/figma/gallery/children-pool.webp',
        '/images/figma/gallery/family.png' => '/images/figma/gallery/family.webp',
    ];

    public function up(): void
    {
        foreach (self::STATIC_IMAGE_MAP as $oldPath => $newPath) {
            DB::table('promos_events')
                ->where('banner_image', $oldPath)
                ->update(['banner_image' => $newPath]);

            DB::table('galleries')
                ->where('image_path', $oldPath)
                ->update(['image_path' => $newPath]);
        }
    }

    public function down(): void
    {
        foreach (self::STATIC_IMAGE_MAP as $oldPath => $newPath) {
            DB::table('promos_events')
                ->where('banner_image', $newPath)
                ->update(['banner_image' => $oldPath]);

            DB::table('galleries')
                ->where('image_path', $newPath)
                ->update(['image_path' => $oldPath]);
        }
    }
};
