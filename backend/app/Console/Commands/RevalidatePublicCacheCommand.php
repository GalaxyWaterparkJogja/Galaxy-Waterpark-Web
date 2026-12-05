<?php

namespace App\Console\Commands;

use App\Enums\PublicCacheTag;
use App\Services\PublicCacheInvalidator;
use Illuminate\Console\Command;

class RevalidatePublicCacheCommand extends Command
{
    protected $signature = 'public-cache:revalidate
        {--tag=* : Specific public cache tag(s) to revalidate; omits to revalidate all}
        {--allow-unconfigured : Exit successfully when FRONTEND_REVALIDATE_URL or REVALIDATE_SECRET is not set}';

    protected $description = 'Trigger on-demand ISR revalidation and disk warm-up on the Next.js frontend';

    public function handle(PublicCacheInvalidator $invalidator): int
    {
        if (! $invalidator->isConfigured()) {
            $this->warn('Frontend revalidation is not configured (set FRONTEND_REVALIDATE_URL and REVALIDATE_SECRET).');

            return $this->option('allow-unconfigured') ? self::SUCCESS : self::FAILURE;
        }

        $requestedTags = array_values(array_filter(
            (array) $this->option('tag'),
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        ));

        if ($requestedTags !== []) {
            $validTags = [];
            foreach ($requestedTags as $rawTag) {
                $enum = PublicCacheTag::tryFrom(trim($rawTag));
                if ($enum === null) {
                    $this->error("Unknown public cache tag: {$rawTag}. Allowed: ".implode(', ', PublicCacheTag::allValues()));

                    return self::INVALID;
                }
                $validTags[] = $enum;
            }

            $ok = $invalidator->invalidateTags($validTags, syncWarm: true);
        } else {
            $ok = $invalidator->invalidateAll(syncWarm: true);
        }

        if (! $ok) {
            $this->error('Frontend cache revalidation failed. Check Laravel logs for details.');

            return self::FAILURE;
        }

        $label = $requestedTags === [] ? 'all public cache tags' : implode(', ', $requestedTags);
        $this->info("Revalidated and warmed {$label}.");

        return self::SUCCESS;
    }
}
