import assert from "node:assert/strict";
import { test } from "node:test";
import {
  canTransitionReviewStatus,
  formatReviewTimestamp,
  getAllowedReviewActions,
  getEmptyTabCopy,
  getReviewStatusFeedback,
  getUndoTargetStatus,
  REVIEW_TABS,
} from "./review-moderation.ts";

test("review moderation tabs include pending, approved, rejected, and archived", () => {
  assert.deepEqual(
    REVIEW_TABS.map((tab) => tab.status),
    ["pending", "approved", "rejected", "archived"],
  );
});

test("moderation state transitions enforce archiving and restoration workflow", () => {
  assert.deepEqual(getAllowedReviewActions("pending"), ["rejected", "approved"]);
  assert.deepEqual(getAllowedReviewActions("approved"), ["archived"]);
  assert.deepEqual(getAllowedReviewActions("rejected"), ["archived"]);
  assert.deepEqual(getAllowedReviewActions("archived"), ["rejected", "approved"]);

  assert.equal(canTransitionReviewStatus("approved", "archived"), true);
  assert.equal(canTransitionReviewStatus("rejected", "archived"), true);
  assert.equal(canTransitionReviewStatus("archived", "approved"), true);
  assert.equal(canTransitionReviewStatus("archived", "rejected"), true);

  assert.equal(canTransitionReviewStatus("pending", "archived"), false);
  assert.equal(canTransitionReviewStatus("approved", "rejected"), false);
  assert.equal(canTransitionReviewStatus("approved", "pending"), false);
  assert.equal(canTransitionReviewStatus("rejected", "approved"), false);
});

test("undo target is offered only for reversible transitions", () => {
  assert.equal(getUndoTargetStatus("approved", "archived"), "approved");
  assert.equal(getUndoTargetStatus("rejected", "archived"), "rejected");
  assert.equal(getUndoTargetStatus("archived", "approved"), "archived");
  assert.equal(getUndoTargetStatus("archived", "rejected"), "archived");

  assert.equal(getUndoTargetStatus("pending", "approved"), null);
  assert.equal(getUndoTargetStatus("pending", "rejected"), null);
  assert.equal(getUndoTargetStatus("approved", "approved"), null);
});

test("review timestamps format cleanly into WIB and handle empty/invalid input", () => {
  assert.equal(formatReviewTimestamp("2026-11-20 03:15:00"), "20 Nov 2026 10:15 WIB");
  assert.equal(formatReviewTimestamp("2026-05-24T02:15:00Z"), "24 Mei 2026 09:15 WIB");
  assert.equal(formatReviewTimestamp(null), "-");
  assert.equal(formatReviewTimestamp(""), "-");
});

test("feedback and empty state copy reflect archived status and search context", () => {
  assert.match(getReviewStatusFeedback("Raka", "archived"), /Arsip/i);
  assert.match(getReviewStatusFeedback("Raka", "approved"), /dipublikasikan/i);

  const archivedEmpty = getEmptyTabCopy("archived", false);
  assert.match(archivedEmpty.title, /Arsip/i);

  const searchEmpty = getEmptyTabCopy("archived", true);
  assert.match(searchEmpty.title, /cocok/i);
});
