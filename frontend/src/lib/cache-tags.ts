export const PUBLIC_CACHE_TAGS = {
  profile: "public-profile",
  tickets: "public-tickets",
  schedule: "public-schedule",
  partners: "public-partners",
  promotions: "public-promotions",
  events: "public-events",
  reviews: "public-reviews",
  catalogs: "public-catalogs",
  gallery: "public-gallery",
} as const;

export type PublicCacheTag =
  (typeof PUBLIC_CACHE_TAGS)[keyof typeof PUBLIC_CACHE_TAGS];

export const ALL_PUBLIC_CACHE_TAGS: readonly PublicCacheTag[] = Object.values(
  PUBLIC_CACHE_TAGS,
);

const PUBLIC_CACHE_TAG_SET = new Set<string>(ALL_PUBLIC_CACHE_TAGS);

export interface RevalidationPathTarget {
  path: string;
  type?: "page" | "layout";
}

export interface RevalidationTargets {
  tags: PublicCacheTag[];
  paths: RevalidationPathTarget[];
  warmPaths: string[];
}

export function isKnownPublicCacheTag(value: string): value is PublicCacheTag {
  return PUBLIC_CACHE_TAG_SET.has(value);
}

/**
 * Maps a mutated admin API endpoint to the public Next.js cache tags and routes
 * that depend on that resource.
 */
export function resolveRevalidationTargets(
  endpoint: string,
): RevalidationTargets {
  const pathOnly = endpoint.split("?")[0].replace(/\/+$/, "");

  if (pathOnly.startsWith("/admin/catalogs")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.catalogs],
      paths: [
        { path: "/katalog" },
        { path: "/katalog/family" },
        { path: "/katalog/sports-wellness" },
        { path: "/katalog/facilities" },
        { path: "/katalog/[category]", type: "page" },
        { path: "/katalog/[category]/[item]", type: "page" },
        { path: "/sitemap.xml" },
        { path: "/llms.txt" },
      ],
      warmPaths: [
        "/katalog",
        "/katalog/family",
        "/katalog/sports-wellness",
        "/katalog/facilities",
      ],
    };
  }

  if (pathOnly.startsWith("/admin/promos-events")) {
    return {
      tags: [
        PUBLIC_CACHE_TAGS.promotions,
        PUBLIC_CACHE_TAGS.events,
        PUBLIC_CACHE_TAGS.partners,
      ],
      paths: [
        { path: "/" },
        { path: "/promo" },
        { path: "/event" },
        { path: "/llms.txt" },
      ],
      warmPaths: ["/", "/promo", "/event"],
    };
  }

  if (pathOnly.startsWith("/admin/partner-description")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.partners],
      paths: [{ path: "/" }],
      warmPaths: ["/"],
    };
  }

  if (
    pathOnly.startsWith("/admin/profile") ||
    pathOnly.startsWith("/admin/company-contact")
  ) {
    return {
      tags: [PUBLIC_CACHE_TAGS.profile],
      paths: [{ path: "/" }, { path: "/llms.txt" }],
      warmPaths: ["/"],
    };
  }

  if (pathOnly.startsWith("/admin/schedule")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.schedule],
      paths: [{ path: "/" }, { path: "/llms.txt" }],
      warmPaths: ["/"],
    };
  }

  if (pathOnly.startsWith("/admin/tickets")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.tickets],
      paths: [{ path: "/" }, { path: "/llms.txt" }],
      warmPaths: ["/"],
    };
  }

  if (pathOnly.startsWith("/admin/gallery")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.gallery],
      paths: [{ path: "/galeri" }],
      warmPaths: ["/galeri"],
    };
  }

  if (pathOnly.startsWith("/admin/reviews")) {
    return {
      tags: [PUBLIC_CACHE_TAGS.reviews],
      paths: [{ path: "/" }],
      warmPaths: ["/"],
    };
  }

  return { tags: [], paths: [], warmPaths: [] };
}
