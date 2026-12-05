<?php

namespace App\Services;

use App\Enums\PublicCacheTag;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PublicCacheInvalidator
{
    /**
     * @param  list<PublicCacheTag|string>  $tags
     */
    public function invalidateTags(array $tags, bool $syncWarm = false): bool
    {
        $normalizedTags = array_values(array_unique(array_filter(array_map(
            static fn (PublicCacheTag|string $tag): string => $tag instanceof PublicCacheTag ? $tag->value : trim($tag),
            $tags,
        ))));

        if ($normalizedTags === []) {
            return false;
        }

        return $this->sendRevalidation(['tags' => $normalizedTags], $syncWarm);
    }

    public function invalidateAll(bool $syncWarm = false): bool
    {
        return $this->sendRevalidation(['all' => true], $syncWarm);
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->secret() !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendRevalidation(array $payload, bool $syncWarm): bool
    {
        $baseUrl = $this->baseUrl();
        $secret = $this->secret();

        if ($baseUrl === '' || $secret === '') {
            return false;
        }

        $timeout = max(2, (int) config('services.frontend_revalidation.timeout', 8));
        $endpoint = "{$baseUrl}/api/revalidate";

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->retry(3, 150, throw: false)
                ->withHeaders([
                    'X-Revalidate-Secret' => $secret,
                ])
                ->post($endpoint, $payload);
        } catch (\Throwable $exception) {
            Log::warning('Frontend cache revalidation request failed.', [
                'endpoint' => $endpoint,
                'payload' => $payload,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Frontend cache revalidation returned an error status.', [
                'endpoint' => $endpoint,
                'payload' => $payload,
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 300),
            ]);

            return false;
        }

        $rawWarmPaths = $response->json('warmPaths', []);
        $warmPaths = is_array($rawWarmPaths)
            ? array_values(array_unique(array_filter(
                $rawWarmPaths,
                static fn (mixed $path): bool => is_string($path) && str_starts_with($path, '/'),
            )))
            : [];

        if ($warmPaths !== []) {
            if ($syncWarm || app()->runningInConsole()) {
                $this->warmPaths($baseUrl, $warmPaths, $timeout);
            } else {
                dispatch(function () use ($baseUrl, $warmPaths, $timeout): void {
                    $this->warmPaths($baseUrl, $warmPaths, $timeout);
                })->afterResponse();
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $warmPaths
     */
    private function warmPaths(string $baseUrl, array $warmPaths, int $timeout): void
    {
        try {
            Http::pool(function (Pool $pool) use ($baseUrl, $warmPaths, $timeout): array {
                return array_map(
                    static fn (string $path) => $pool
                        ->as($path)
                        ->timeout($timeout)
                        ->withHeaders(['x-revalidate-warm' => '1'])
                        ->get("{$baseUrl}{$path}"),
                    $warmPaths,
                );
            });
        } catch (\Throwable $exception) {
            Log::warning('Frontend ISR warm-up failed after revalidation.', [
                'base_url' => $baseUrl,
                'paths' => $warmPaths,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function baseUrl(): string
    {
        return rtrim(trim((string) config('services.frontend_revalidation.url', '')), '/');
    }

    private function secret(): string
    {
        return trim((string) config('services.frontend_revalidation.secret', ''));
    }
}
