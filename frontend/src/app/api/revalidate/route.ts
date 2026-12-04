import { revalidatePath, revalidateTag } from "next/cache";
import { NextResponse, type NextRequest } from "next/server";
import {
  ALL_PUBLIC_CACHE_TAGS,
  isKnownPublicCacheTag,
  type RevalidationPathTarget,
} from "@/lib/cache-tags";
import { getApiBaseUrl } from "@/services/api-client";

const ALLOWED_PATHS = new Set([
  "/",
  "/katalog",
  "/katalog/family",
  "/katalog/sports-wellness",
  "/katalog/facilities",
  "/katalog/[category]",
  "/katalog/[category]/[item]",
  "/promo",
  "/event",
  "/galeri",
  "/sitemap.xml",
  "/llms.txt",
]);

interface RevalidateBody {
  all?: boolean;
  tags?: unknown;
  paths?: unknown;
}

async function verifyAdminBearerToken(authHeader: string): Promise<boolean> {
  const response = await fetch(`${getApiBaseUrl()}/admin/account`, {
    method: "GET",
    headers: {
      Accept: "application/json",
      Authorization: authHeader,
    },
    cache: "no-store",
    signal: AbortSignal.timeout(8_000),
  });
  return response.ok;
}

export async function POST(request: NextRequest) {
  const authHeader = request.headers.get("authorization")?.trim() ?? "";
  if (!/^Bearer\s+\S+$/i.test(authHeader)) {
    return NextResponse.json(
      { revalidated: false, message: "Unauthorized." },
      { status: 401, headers: { "Cache-Control": "no-store" } },
    );
  }

  let authorized = false;
  try {
    authorized = await verifyAdminBearerToken(authHeader);
  } catch {
    return NextResponse.json(
      { revalidated: false, message: "Authentication backend unavailable." },
      { status: 502, headers: { "Cache-Control": "no-store" } },
    );
  }

  if (!authorized) {
    return NextResponse.json(
      { revalidated: false, message: "Forbidden." },
      { status: 401, headers: { "Cache-Control": "no-store" } },
    );
  }

  let body: RevalidateBody = {};
  try {
    body = (await request.json()) as RevalidateBody;
  } catch {
    body = { all: true };
  }

  const tags = body.all
    ? [...ALL_PUBLIC_CACHE_TAGS]
    : Array.isArray(body.tags)
      ? body.tags.filter(
          (tag): tag is (typeof ALL_PUBLIC_CACHE_TAGS)[number] =>
            typeof tag === "string" && isKnownPublicCacheTag(tag),
        )
      : [];

  const paths: RevalidationPathTarget[] = body.all
    ? [{ path: "/", type: "layout" }]
    : Array.isArray(body.paths)
      ? body.paths.filter((entry): entry is RevalidationPathTarget => {
          if (!entry || typeof entry !== "object") return false;
          const candidate = entry as { path?: unknown; type?: unknown };
          if (
            typeof candidate.path !== "string" ||
            !ALLOWED_PATHS.has(candidate.path)
          ) {
            return false;
          }
          return (
            candidate.type === undefined ||
            candidate.type === "page" ||
            candidate.type === "layout"
          );
        })
      : [];

  for (const tag of tags) {
    // Expire immediately so the next request pulls fresh data synchronously.
    revalidateTag(tag, { expire: 0 });
  }

  for (const target of paths) {
    revalidatePath(target.path, target.type);
  }

  return NextResponse.json(
    {
      revalidated: true,
      tags,
      paths,
      now: Date.now(),
    },
    { status: 200, headers: { "Cache-Control": "no-store" } },
  );
}
