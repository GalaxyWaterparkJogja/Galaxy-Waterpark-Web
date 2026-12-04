/**
 * Pure review moderation state machine & display helpers shared by Admin Ulasan.
 *
 * Kept free of React/Next imports so every transition rule and formatter can be
 * unit-tested directly with `node --test`.
 */

export type ReviewStatus = "pending" | "approved" | "rejected" | "archived";

export interface AdminReviewRecord {
  id: number;
  reviewer_name: string;
  reviewer_email: string | null;
  rating: number | string;
  comment_text: string;
  status: ReviewStatus;
  moderated_by: number | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface AdminReviewCounts {
  pending: number;
  approved: number;
  rejected: number;
  archived: number;
  total: number;
}

export interface AdminReviewsPagination {
  page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface AdminReviewsResponse {
  items: AdminReviewRecord[];
  counts: AdminReviewCounts;
  pagination: AdminReviewsPagination;
}

export interface ReviewTabMeta {
  status: ReviewStatus;
  label: string;
}

export const REVIEW_TABS: readonly ReviewTabMeta[] = [
  { status: "pending", label: "Menunggu" },
  { status: "approved", label: "Dipublikasi" },
  { status: "rejected", label: "Ditolak" },
  { status: "archived", label: "Diarsipkan" },
] as const;

/**
 * Valid moderation status transitions mirroring backend `AdminContentController`:
 * - pending  -> approved | rejected
 * - approved -> archived
 * - rejected -> archived
 * - archived -> approved | rejected
 */
const ALLOWED_TRANSITIONS: Readonly<Record<ReviewStatus, readonly ReviewStatus[]>> = {
  pending: ["rejected", "approved"],
  approved: ["archived"],
  rejected: ["archived"],
  archived: ["rejected", "approved"],
};

export function getAllowedReviewActions(status: ReviewStatus): readonly ReviewStatus[] {
  return ALLOWED_TRANSITIONS[status] ?? [];
}

export function canTransitionReviewStatus(
  from: ReviewStatus,
  to: ReviewStatus,
): boolean {
  return (ALLOWED_TRANSITIONS[from] ?? []).includes(to);
}

/**
 * Returns the previous status as an undo target only when transitioning back
 * is allowed by the moderation state machine (e.g. approved <-> archived,
 * rejected <-> archived).
 */
export function getUndoTargetStatus(
  previous: ReviewStatus,
  next: ReviewStatus,
): ReviewStatus | null {
  if (previous === next) return null;
  return canTransitionReviewStatus(next, previous) ? previous : null;
}

export function getReviewStatusLabel(status: ReviewStatus): string {
  switch (status) {
    case "pending":
      return "Menunggu";
    case "approved":
      return "Dipublikasi";
    case "rejected":
      return "Ditolak";
    case "archived":
      return "Diarsipkan";
  }
}

export function getReviewActionLabel(targetStatus: ReviewStatus): string {
  switch (targetStatus) {
    case "approved":
      return "Publikasi";
    case "rejected":
      return "Tolak";
    case "archived":
      return "Arsipkan";
    case "pending":
      return "Menunggu";
  }
}

export function getReviewStatusFeedback(
  reviewerName: string,
  nextStatus: ReviewStatus,
): string {
  const safeName = reviewerName.trim() || "pengunjung";
  switch (nextStatus) {
    case "approved":
      return `Ulasan dari ${safeName} dipublikasikan ke situs.`;
    case "rejected":
      return `Ulasan dari ${safeName} ditolak.`;
    case "archived":
      return `Ulasan dari ${safeName} dipindahkan ke Arsip.`;
    case "pending":
      return `Status ulasan dari ${safeName} diperbarui.`;
  }
}

export function getEmptyTabCopy(
  status: ReviewStatus,
  hasSearch: boolean,
): { title: string; detail: string } {
  if (hasSearch) {
    return {
      title: "Tidak ada ulasan yang cocok",
      detail: "Coba ubah kata kunci pencarian atau hapus filter pencarian untuk melihat semua ulasan di tab ini.",
    };
  }

  switch (status) {
    case "pending":
      return {
        title: "Semua ulasan baru sudah dimoderasi",
        detail: "Ulasan baru dari pengunjung yang menunggu persetujuan akan muncul di sini.",
      };
    case "approved":
      return {
        title: "Belum ada ulasan yang dipublikasikan",
        detail: "Publikasikan ulasan dari tab Menunggu atau Diarsipkan untuk menampilkannya di halaman utama.",
      };
    case "rejected":
      return {
        title: "Tidak ada ulasan yang ditolak",
        detail: "Ulasan yang ditolak dari tab Menunggu atau Diarsipkan akan tercatat di sini.",
      };
    case "archived":
      return {
        title: "Arsip ulasan masih kosong",
        detail: "Ulasan yang dipublikasi atau ditolak dapat diarsipkan di sini, lalu dipublikasikan atau ditolak kembali kapan saja.",
      };
  }
}

const MONTHS_ID = [
  "Jan",
  "Feb",
  "Mar",
  "Apr",
  "Mei",
  "Jun",
  "Jul",
  "Agu",
  "Sep",
  "Okt",
  "Nov",
  "Des",
] as const;

export function formatReviewTimestamp(value: string | null | undefined): string {
  if (!value) return "-";
  const trimmed = value.trim();
  if (!trimmed) return "-";

  // SQL timestamps like "2026-11-20 03:15:00" lack timezone info; parse as UTC
  // when no explicit timezone offset is present so WIB (+07:00) display stays consistent.
  const normalized =
    /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(trimmed)
      ? `${trimmed.replace(" ", "T")}Z`
      : trimmed;

  const date = new Date(normalized);
  if (Number.isNaN(date.getTime())) {
    return trimmed;
  }

  // Convert to WIB (UTC+7) deterministically across Node/browser timezones
  const wibMs = date.getTime() + 7 * 60 * 60 * 1000;
  const wib = new Date(wibMs);
  const day = String(wib.getUTCDate()).padStart(2, "0");
  const month = MONTHS_ID[wib.getUTCMonth()];
  const year = wib.getUTCFullYear();
  const hours = String(wib.getUTCHours()).padStart(2, "0");
  const minutes = String(wib.getUTCMinutes()).padStart(2, "0");

  return `${day} ${month} ${year} ${hours}:${minutes} WIB`;
}
