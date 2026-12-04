import assert from "node:assert/strict";
import { test } from "node:test";
import {
  ALL_PUBLIC_CACHE_TAGS,
  PUBLIC_CACHE_TAGS,
  isKnownPublicCacheTag,
  resolveRevalidationTargets,
} from "./cache-tags.ts";

test("resolveRevalidationTargets maps every admin content mutation to matching tags and paths", () => {
  assert.deepEqual(resolveRevalidationTargets("/admin/catalogs/12").tags, [
    PUBLIC_CACHE_TAGS.catalogs,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/promos-events").tags, [
    PUBLIC_CACHE_TAGS.promotions,
    PUBLIC_CACHE_TAGS.events,
    PUBLIC_CACHE_TAGS.partners,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/partner-description").tags, [
    PUBLIC_CACHE_TAGS.partners,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/profile").tags, [
    PUBLIC_CACHE_TAGS.profile,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/company-contact").tags, [
    PUBLIC_CACHE_TAGS.profile,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/schedule").tags, [
    PUBLIC_CACHE_TAGS.schedule,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/tickets/4").tags, [
    PUBLIC_CACHE_TAGS.tickets,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/gallery/7?foo=1").tags, [
    PUBLIC_CACHE_TAGS.gallery,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/reviews/3").tags, [
    PUBLIC_CACHE_TAGS.reviews,
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/catalogs/12").warmPaths, [
    "/katalog",
    "/katalog/family",
    "/katalog/sports-wellness",
    "/katalog/facilities",
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/gallery/7?foo=1").warmPaths, [
    "/galeri",
  ]);
  assert.deepEqual(resolveRevalidationTargets("/admin/promos-events").warmPaths, [
    "/",
    "/promo",
    "/event",
  ]);
});

test("resolveRevalidationTargets ignores auth/account endpoints", () => {
  assert.deepEqual(resolveRevalidationTargets("/admin/login"), {
    tags: [],
    paths: [],
    warmPaths: [],
  });
  assert.deepEqual(resolveRevalidationTargets("/admin/logout"), {
    tags: [],
    paths: [],
    warmPaths: [],
  });
  assert.deepEqual(resolveRevalidationTargets("/admin/account"), {
    tags: [],
    paths: [],
    warmPaths: [],
  });
});

test("isKnownPublicCacheTag validates against allowlisted public tags only", () => {
  for (const tag of ALL_PUBLIC_CACHE_TAGS) {
    assert.equal(isKnownPublicCacheTag(tag), true);
  }
  assert.equal(isKnownPublicCacheTag("unknown-tag"), false);
});
