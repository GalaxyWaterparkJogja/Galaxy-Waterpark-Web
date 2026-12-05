import { timingSafeEqual } from "node:crypto";
import { revalidatePath, revalidateTag } from "next/cache";
import { NextResponse, type NextRequest } from "next/server";
import {
  isKnownPublicCacheTag,
  resolveAllRevalidationTargets,
  resolveTargetsForTags,
  type PublicCacheTag,
} from "@/lib/cache-tags";

interface RevalidateBody {
  all?: boolean;
  tags?: unknown;
}

function hasValidSecret(provided: string, expected: string): boolean {
  const providedBuf = Buffer.from(provided, "utf8");
  const expectedBuf = Buffer.from(expected, "utf8");
  if (providedBuf.length !== expectedBuf.length) {
    return false;
  }
  return timingSafeEqual(providedBuf, expectedBuf);
}

export async function POST(request: NextRequest) {
  const expectedSecret = process.env.REVALIDATE_SECRET?.trim() ?? "";
  if (!expectedSecret) {
    return NextResponse.json(
      { revalidated: false, message: "Revalidation secret is not configured." },
      { status: 503, headers: { "Cache-Control": "no-store" } },
    );
  }

  const providedSecret =
    request.headers.get("x-revalidate-secret")?.trim() ?? "";
  if (!providedSecret || !hasValidSecret(providedSecret, expectedSecret)) {
    return NextResponse.json(
      { revalidated: false, message: "Unauthorized." },
      { status: 401, headers: { "Cache-Control": "no-store" } },
    );
  }

  let body: RevalidateBody = {};
  try {
    body = (await request.json()) as RevalidateBody;
  } catch {
    body = { all: true };
  }

  const targets = body.all
    ? resolveAllRevalidationTargets()
    : resolveTargetsForTags(
        Array.isArray(body.tags)
          ? body.tags.filter(
              (tag): tag is PublicCacheTag =>
                typeof tag === "string" && isKnownPublicCacheTag(tag),
            )
          : [],
      );

  for (const tag of targets.tags) {
    // Expire immediately so the next request pulls fresh data synchronously.
    revalidateTag(tag, { expire: 0 });
  }

  for (const target of targets.paths) {
    revalidatePath(target.path, target.type);
  }

  return NextResponse.json(
    {
      revalidated: true,
      tags: targets.tags,
      paths: targets.paths,
      warmPaths: targets.warmPaths,
      now: Date.now(),
    },
    { status: 200, headers: { "Cache-Control": "no-store" } },
  );
}
