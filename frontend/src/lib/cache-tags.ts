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

/**
 * Long safety-net TTL for public ISR fetches; normal updates are pushed
 * immediately via Laravel's server-to-server `/api/revalidate` webhook.
 */
export const PUBLIC_ISR_REVALIDATE_SECONDS = 3600;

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

interface TagRouteMapping {
  paths: readonly RevalidationPathTarget[];
  warmPaths: readonly string[];
}

const TAG_ROUTE_MAP: Record<PublicCacheTag, TagRouteMapping> = {
  [PUBLIC_CACHE_TAGS.profile]: {
    paths: [{ path: "/" }, { path: "/llms.txt" }],
    warmPaths: ["/"],
  },
  [PUBLIC_CACHE_TAGS.tickets]: {
    paths: [{ path: "/" }, { path: "/llms.txt" }],
    warmPaths: ["/"],
  },
  [PUBLIC_CACHE_TAGS.schedule]: {
    paths: [{ path: "/" }, { path: "/llms.txt" }],
    warmPaths: ["/"],
  },
  [PUBLIC_CACHE_TAGS.partners]: {
    paths: [{ path: "/" }, { path: "/llms.txt" }],
    warmPaths: ["/"],
  },
  [PUBLIC_CACHE_TAGS.promotions]: {
    paths: [{ path: "/" }, { path: "/promo" }, { path: "/llms.txt" }],
    warmPaths: ["/", "/promo"],
  },
  [PUBLIC_CACHE_TAGS.events]: {
    paths: [{ path: "/" }, { path: "/event" }, { path: "/llms.txt" }],
    warmPaths: ["/", "/event"],
  },
  [PUBLIC_CACHE_TAGS.reviews]: {
    paths: [{ path: "/" }],
    warmPaths: ["/"],
  },
  [PUBLIC_CACHE_TAGS.catalogs]: {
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
  },
  [PUBLIC_CACHE_TAGS.gallery]: {
    paths: [{ path: "/galeri" }],
    warmPaths: ["/galeri"],
  },
};

export function isKnownPublicCacheTag(value: string): value is PublicCacheTag {
  return PUBLIC_CACHE_TAG_SET.has(value);
}

/**
 * Resolves the deduplicated Next.js ISR paths and concrete warm-up URLs that
 * depend on the given set of public cache tags.
 */
export function resolveTargetsForTags(
  tags: readonly PublicCacheTag[],
): RevalidationTargets {
  const uniqueTags = Array.from(new Set(tags));
  const pathSeen = new Set<string>();
  const paths: RevalidationPathTarget[] = [];
  const warmSet = new Set<string>();

  for (const tag of uniqueTags) {
    const mapping = TAG_ROUTE_MAP[tag];
    for (const target of mapping.paths) {
      const key = `${target.path}|${target.type ?? ""}`;
      if (!pathSeen.has(key)) {
        pathSeen.add(key);
        paths.push({ ...target });
      }
    }
    for (const warmPath of mapping.warmPaths) {
      warmSet.add(warmPath);
    }
  }

  return {
    tags: uniqueTags,
    paths,
    warmPaths: Array.from(warmSet),
  };
}

export function resolveAllRevalidationTargets(): RevalidationTargets {
  const resolved = resolveTargetsForTags(ALL_PUBLIC_CACHE_TAGS);
  return {
    tags: resolved.tags,
    paths: [{ path: "/", type: "layout" }, ...resolved.paths],
    warmPaths: resolved.warmPaths,
  };
}
