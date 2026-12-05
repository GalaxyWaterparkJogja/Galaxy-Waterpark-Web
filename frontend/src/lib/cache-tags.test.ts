import assert from "node:assert/strict";
import { test } from "node:test";
import {
  ALL_PUBLIC_CACHE_TAGS,
  PUBLIC_CACHE_TAGS,
  isKnownPublicCacheTag,
  resolveAllRevalidationTargets,
  resolveTargetsForTags,
} from "./cache-tags.ts";

test("resolveTargetsForTags maps each public cache tag to its affected paths and warmPaths", () => {
  const catalog = resolveTargetsForTags([PUBLIC_CACHE_TAGS.catalogs]);
  assert.deepEqual(catalog.tags, [PUBLIC_CACHE_TAGS.catalogs]);
  assert.deepEqual(catalog.warmPaths, [
    "/katalog",
    "/katalog/family",
    "/katalog/sports-wellness",
    "/katalog/facilities",
  ]);
  assert.ok(catalog.paths.some((p) => p.path === "/katalog/[category]" && p.type === "page"));
  assert.ok(catalog.paths.some((p) => p.path === "/katalog/[category]/[item]" && p.type === "page"));
  assert.ok(catalog.paths.some((p) => p.path === "/sitemap.xml"));

  const gallery = resolveTargetsForTags([PUBLIC_CACHE_TAGS.gallery]);
  assert.deepEqual(gallery.warmPaths, ["/galeri"]);
  assert.deepEqual(gallery.paths, [{ path: "/galeri" }]);

  const promoAndEvent = resolveTargetsForTags([
    PUBLIC_CACHE_TAGS.promotions,
    PUBLIC_CACHE_TAGS.events,
    PUBLIC_CACHE_TAGS.promotions,
  ]);
  assert.deepEqual(promoAndEvent.tags, [
    PUBLIC_CACHE_TAGS.promotions,
    PUBLIC_CACHE_TAGS.events,
  ]);
  assert.deepEqual(promoAndEvent.warmPaths, ["/", "/promo", "/event"]);
  assert.equal(
    promoAndEvent.paths.filter((p) => p.path === "/").length,
    1,
  );
});

test("resolveAllRevalidationTargets covers every public cache tag and concrete public route", () => {
  const all = resolveAllRevalidationTargets();
  assert.deepEqual(all.tags, [...ALL_PUBLIC_CACHE_TAGS]);
  assert.ok(all.paths.some((p) => p.path === "/" && p.type === "layout"));
  for (const route of [
    "/",
    "/katalog",
    "/katalog/family",
    "/katalog/sports-wellness",
    "/katalog/facilities",
    "/promo",
    "/event",
    "/galeri",
  ]) {
    assert.ok(all.warmPaths.includes(route), `missing warmPath ${route}`);
  }
});

test("isKnownPublicCacheTag validates against allowlisted public tags only", () => {
  for (const tag of ALL_PUBLIC_CACHE_TAGS) {
    assert.equal(isKnownPublicCacheTag(tag), true);
  }
  assert.equal(isKnownPublicCacheTag("unknown-tag"), false);
});
