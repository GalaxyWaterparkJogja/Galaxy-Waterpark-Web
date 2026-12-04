import type { NextConfig } from "next";

const configuredDevOrigins = (process.env.NEXT_ALLOWED_DEV_ORIGINS ?? "")
  .split(",")
  .map((origin) => origin.trim())
  .filter(Boolean);

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "SAMEORIGIN" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  {
    key: "Permissions-Policy",
    value: "camera=(), microphone=(), geolocation=()",
  },
  {
    key: "Strict-Transport-Security",
    value: "max-age=31536000; includeSubDomains",
  },
];

const noEdgeCacheHeaders = [
  {
    key: "Cache-Control",
    value: "private, no-cache, no-store, max-age=0, must-revalidate",
  },
];

const nextConfig: NextConfig = {
  reactCompiler: true,
  poweredByHeader: false,
  productionBrowserSourceMaps: false,
  typescript: {
    // Typecheck via `npm run typecheck`; prevents spawning tsc inside constrained LVE builds.
    ignoreBuildErrors: true,
  },
  experimental: {
    cpus: 1,
    webpackBuildWorker: false,
    workerThreads: true,
    staticGenerationMaxConcurrency: 1,
    staleTimes: {
      dynamic: 0,
      static: 30,
    },
  },
  allowedDevOrigins:
    configuredDevOrigins.length > 0
      ? configuredDevOrigins
      : ["127.0.0.1", "localhost"],
  images: {
    unoptimized: true,
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: securityHeaders,
      },
      {
        source: "/admin",
        headers: [
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
          ...noEdgeCacheHeaders,
        ],
      },
      {
        source: "/admin/:path*",
        headers: [
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
          ...noEdgeCacheHeaders,
        ],
      },
      // Keep Next.js server-side ISR caching active (x-nextjs-cache: HIT) while
      // preventing Hostinger hCDN and browsers from serving stale HTML in front
      // of on-demand revalidation. Static assets (/_next/static, /images) stay cached.
      ...[
        "/",
        "/galeri",
        "/promo",
        "/event",
        "/katalog",
        "/katalog/:path*",
        "/ulasan",
        "/sitemap.xml",
        "/llms.txt",
      ].map((source) => ({
        source,
        headers: noEdgeCacheHeaders,
      })),
    ];
  },
};

export default nextConfig;
