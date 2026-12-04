"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { Spinner } from "@/components/ui";
import { SearchIcon } from "@/components/ui/icons";
import { adminApiRequest, getAdminSession } from "@/lib/admin-auth";
import {
  formatReviewTimestamp,
  getAllowedReviewActions,
  getEmptyTabCopy,
  getReviewActionLabel,
  getReviewStatusFeedback,
  getReviewStatusLabel,
  getUndoTargetStatus,
  REVIEW_TABS,
  type AdminReviewCounts,
  type AdminReviewRecord,
  type AdminReviewsPagination,
  type AdminReviewsResponse,
  type ReviewStatus,
} from "@/lib/review-moderation";
import adminStyles from "../admin.module.css";
import styles from "./ulasan.module.css";

const PER_PAGE = 20;
const EXPAND_THRESHOLD = 180;

const EMPTY_COUNTS: AdminReviewCounts = {
  pending: 0,
  approved: 0,
  rejected: 0,
  archived: 0,
  total: 0,
};

const EMPTY_PAGINATION: AdminReviewsPagination = {
  page: 1,
  per_page: PER_PAGE,
  total: 0,
  last_page: 1,
};

interface ToastState {
  message: string;
  undo?: {
    reviewId: number;
    reviewerName: string;
    currentStatus: ReviewStatus;
    targetStatus: ReviewStatus;
  };
}

function formatRatingNumber(value: number): string {
  return Number.isInteger(value)
    ? String(value)
    : value.toFixed(1).replace(".", ",");
}

function ArchiveIcon() {
  return (
    <svg
      width="14"
      height="14"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <polyline points="21 8 21 21 3 21 3 8" />
      <rect x="1" y="3" width="22" height="5" />
      <line x1="10" y1="12" x2="14" y2="12" />
    </svg>
  );
}

export default function AdminUlasanPage() {
  const [reviews, setReviews] = useState<AdminReviewRecord[]>([]);
  const [counts, setCounts] = useState<AdminReviewCounts>(EMPTY_COUNTS);
  const [pagination, setPagination] = useState<AdminReviewsPagination>(EMPTY_PAGINATION);
  const [activeTab, setActiveTab] = useState<ReviewStatus>("pending");
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState("");
  const [debouncedSearch, setDebouncedSearch] = useState("");

  const [isLoading, setIsLoading] = useState(true);
  const [mutatingId, setMutatingId] = useState<number | null>(null);
  const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>({});
  const [error, setError] = useState("");
  const [toast, setToast] = useState<ToastState | null>(null);
  const toastTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const requestIdRef = useRef(0);

  const showToast = useCallback((nextToast: ToastState) => {
    if (toastTimerRef.current) clearTimeout(toastTimerRef.current);
    setToast(nextToast);
    toastTimerRef.current = setTimeout(() => setToast(null), 5000);
  }, []);

  useEffect(() => {
    return () => {
      if (toastTimerRef.current) clearTimeout(toastTimerRef.current);
    };
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const loadReviews = useCallback(
    async (
      status: ReviewStatus = activeTab,
      requestedPage: number = page,
      searchTerm: string = debouncedSearch,
    ) => {
      const session = getAdminSession();
      if (!session) {
        setError("Sesi admin tidak ditemukan. Silakan masuk kembali.");
        setIsLoading(false);
        return;
      }

      const currentRequestId = ++requestIdRef.current;
      setIsLoading(true);
      try {
        const params = new URLSearchParams({
          status,
          page: String(requestedPage),
          per_page: String(PER_PAGE),
        });
        if (searchTerm) {
          params.set("search", searchTerm);
        }

        const payload = await adminApiRequest<AdminReviewsResponse>(
          `/admin/reviews?${params.toString()}`,
          session.token,
        );

        if (currentRequestId !== requestIdRef.current) return;

        setReviews(payload.items);
        setCounts(payload.counts);
        setPagination(payload.pagination);
        if (payload.pagination.page !== requestedPage) {
          setPage(payload.pagination.page);
        }
        setError("");
      } catch (reason) {
        if (currentRequestId !== requestIdRef.current) return;
        setError(
          reason instanceof Error
            ? reason.message
            : "Daftar ulasan tidak dapat dimuat.",
        );
      } finally {
        if (currentRequestId === requestIdRef.current) {
          setIsLoading(false);
        }
      }
    },
    [activeTab, page, debouncedSearch],
  );

  useEffect(() => {
    void Promise.resolve().then(() =>
      loadReviews(activeTab, page, debouncedSearch),
    );
  }, [activeTab, page, debouncedSearch, loadReviews]);

  const handleTabChange = (status: ReviewStatus) => {
    if (status === activeTab) return;
    setActiveTab(status);
    setPage(1);
    setExpandedIds({});
  };

  const handleUpdateStatus = async (
    reviewId: number,
    reviewerName: string,
    previousStatus: ReviewStatus,
    targetStatus: ReviewStatus,
    isUndo = false,
  ) => {
    const session = getAdminSession();
    if (!session) {
      setError("Sesi admin tidak ditemukan. Silakan masuk kembali.");
      return;
    }

    setMutatingId(reviewId);
    setError("");
    try {
      await adminApiRequest<AdminReviewRecord>(
        `/admin/reviews/${reviewId}`,
        session.token,
        {
          method: "PATCH",
          body: JSON.stringify({ status: targetStatus }),
        },
      );

      await loadReviews(activeTab, page, debouncedSearch);

      const undoTarget = isUndo
        ? null
        : getUndoTargetStatus(previousStatus, targetStatus);

      showToast({
        message: getReviewStatusFeedback(reviewerName, targetStatus),
        undo: undoTarget
          ? {
              reviewId,
              reviewerName,
              currentStatus: targetStatus,
              targetStatus: undoTarget,
            }
          : undefined,
      });
    } catch (reason) {
      setError(
        reason instanceof Error
          ? reason.message
          : "Status ulasan gagal diperbarui.",
      );
    } finally {
      setMutatingId(null);
    }
  };

  const toggleExpanded = (id: number) => {
    setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
  };

  const emptyCopy = getEmptyTabCopy(activeTab, debouncedSearch.length > 0);
  const rangeStart =
    pagination.total === 0 ? 0 : (pagination.page - 1) * pagination.per_page + 1;
  const rangeEnd = Math.min(
    pagination.total,
    pagination.page * pagination.per_page,
  );

  return (
    <div className={styles.page}>
      {toast && (
        <div className={styles.toast} role="status" aria-live="polite">
          <span>{toast.message}</span>
          {toast.undo && (
            <button
              type="button"
              className={styles.toastUndoBtn}
              disabled={mutatingId === toast.undo.reviewId}
              onClick={() => {
                const undo = toast.undo;
                if (!undo) return;
                void handleUpdateStatus(
                  undo.reviewId,
                  undo.reviewerName,
                  undo.currentStatus,
                  undo.targetStatus,
                  true,
                );
              }}
            >
              Urungkan
            </button>
          )}
        </div>
      )}

      <div className={adminStyles.pageHeader}>
        <div>
          <h1 className={adminStyles.pageTitle}>Seleksi Ulasan</h1>
          <p className={styles.pageSubtitle}>
            Moderasi ulasan pengunjung, arsipkan ulasan yang sudah dipublikasi atau ditolak, dan pulihkan ulasan dari arsip kapan saja.
          </p>
        </div>
      </div>

      {error && (
        <div className={styles.errorAlert} role="alert">
          <span>{error}</span>
          <button
            type="button"
            className={styles.errorRetryBtn}
            onClick={() => void loadReviews(activeTab, page, debouncedSearch)}
          >
            Coba lagi
          </button>
        </div>
      )}

      <div className={styles.tableCard}>
        <div className={styles.tableToolbar}>
          <div className={styles.toolbarSearch}>
            <SearchIcon size={15} className={styles.toolbarSearchIcon} />
            <input
              type="search"
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Cari nama atau isi ulasan..."
              aria-label="Cari ulasan berdasarkan nama atau isi komentar"
              className={styles.toolbarSearchInput}
            />
            {searchInput && (
              <button
                type="button"
                className={styles.toolbarSearchClear}
                onClick={() => setSearchInput("")}
                aria-label="Hapus pencarian"
              >
                &times;
              </button>
            )}
          </div>

          <div
            className={styles.tabPillBar}
            role="tablist"
            aria-label="Filter status ulasan"
          >
            {REVIEW_TABS.map((tab) => {
              const isSelected = activeTab === tab.status;
              const tabCount = counts[tab.status];
              return (
                <button
                  key={tab.status}
                  type="button"
                  role="tab"
                  aria-selected={isSelected}
                  className={`${styles.tabPill} ${
                    isSelected ? styles.tabPillActive : ""
                  }`}
                  onClick={() => handleTabChange(tab.status)}
                >
                  <span>{tab.label}</span>
                  <span className={styles.tabCount}>({tabCount})</span>
                </button>
              );
            })}
          </div>
        </div>

        <div className={styles.tableScroll}>
          <table className={`${adminStyles.table} ${styles.reviewsTable}`}>
            <thead>
              <tr>
                <th style={{ width: "18%" }}>Nama Pengunjung</th>
                <th style={{ width: "14%" }}>Rating</th>
                <th style={{ width: "36%" }}>Isi Ulasan</th>
                <th style={{ width: "14%" }}>Tanggal Kirim</th>
                <th style={{ width: "18%" }}>Moderasi</th>
              </tr>
            </thead>
            <tbody>
              {isLoading ? (
                Array.from({ length: 4 }).map((_, index) => (
                  <tr key={index} className={styles.skeletonRow} aria-hidden="true">
                    <td>
                      <span className={styles.skeletonBar} style={{ width: "75%" }} />
                    </td>
                    <td>
                      <span className={styles.skeletonBar} style={{ width: "80%" }} />
                    </td>
                    <td>
                      <span className={styles.skeletonBar} style={{ width: "92%" }} />
                    </td>
                    <td>
                      <span className={styles.skeletonBar} style={{ width: "70%" }} />
                    </td>
                    <td>
                      <span className={styles.skeletonBar} style={{ width: "85%" }} />
                    </td>
                  </tr>
                ))
              ) : reviews.length === 0 ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    <div className={styles.emptyState}>
                      <p className={styles.emptyTitle}>{emptyCopy.title}</p>
                      <p className={styles.emptyDetail}>{emptyCopy.detail}</p>
                    </div>
                  </td>
                </tr>
              ) : (
                reviews.map((review) => {
                  const actions = getAllowedReviewActions(review.status);
                  const isBusy = mutatingId === review.id;
                  const isLong = review.comment_text.length > EXPAND_THRESHOLD;
                  const isExpanded = Boolean(expandedIds[review.id]);
                  const showStatusBadge =
                    review.status === "approved" || review.status === "rejected";
                  const rating = Math.max(0, Math.min(5, Number(review.rating) || 0));
                  const formattedRating = formatRatingNumber(rating);

                  return (
                    <tr key={review.id}>
                      <td className={styles.reviewerName}>
                        {review.reviewer_name}
                      </td>
                      <td>
                        <div
                          className={styles.starRating}
                          aria-label={`${formattedRating} dari 5 bintang`}
                        >
                          {Array.from({ length: 5 }).map((_, starIndex) => (
                            <svg
                              key={starIndex}
                              width="15"
                              height="15"
                              viewBox="0 0 24 24"
                              aria-hidden="true"
                            >
                              <defs>
                                <clipPath id={`review-star-${review.id}-${starIndex}`}>
                                  <rect
                                    width={24 * Math.max(0, Math.min(1, rating - starIndex))}
                                    height="24"
                                  />
                                </clipPath>
                              </defs>
                              <polygon
                                points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"
                                fill="currentColor"
                                clipPath={`url(#review-star-${review.id}-${starIndex})`}
                              />
                              <polygon
                                points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.6"
                              />
                            </svg>
                          ))}
                          <span className={styles.ratingNumber}>{formattedRating}/5</span>
                        </div>
                      </td>
                      <td className={styles.commentCell}>
                        <p
                          className={`${styles.commentText} ${
                            isLong && !isExpanded ? styles.commentClamped : ""
                          }`}
                        >
                          {review.comment_text}
                        </p>
                        {isLong && (
                          <button
                            type="button"
                            className={styles.expandBtn}
                            onClick={() => toggleExpanded(review.id)}
                          >
                            {isExpanded ? "Tampilkan lebih ringkas" : "Lihat selengkapnya"}
                          </button>
                        )}
                      </td>
                      <td className={styles.dateCell}>
                        {formatReviewTimestamp(review.created_at)}
                      </td>
                      <td>
                        <div className={styles.moderationStack}>
                          {showStatusBadge && (
                            <span
                              className={`${styles.statusBadge} ${
                                review.status === "approved"
                                  ? styles.badgeApproved
                                  : styles.badgeRejected
                              }`}
                            >
                              {getReviewStatusLabel(review.status)}
                            </span>
                          )}
                          <div className={styles.moderationActions}>
                            {actions.map((targetStatus) => {
                              const buttonClass =
                                targetStatus === "approved"
                                  ? styles.btnPublikasi
                                  : targetStatus === "rejected"
                                    ? styles.btnTolak
                                    : styles.btnArsip;

                              return (
                                <button
                                  key={targetStatus}
                                  type="button"
                                  className={buttonClass}
                                  disabled={isBusy}
                                  aria-label={`${getReviewActionLabel(targetStatus)} ulasan dari ${review.reviewer_name}`}
                                  onClick={() =>
                                    void handleUpdateStatus(
                                      review.id,
                                      review.reviewer_name,
                                      review.status,
                                      targetStatus,
                                    )
                                  }
                                >
                                  {isBusy ? (
                                    <Spinner size={12} />
                                  ) : (
                                    targetStatus === "archived" && <ArchiveIcon />
                                  )}
                                  <span>{getReviewActionLabel(targetStatus)}</span>
                                </button>
                              );
                            })}
                          </div>
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        {!isLoading && pagination.total > 0 && (
          <div className={styles.paginationBar}>
            <p className={styles.paginationInfo}>
              Menampilkan {rangeStart}–{rangeEnd} dari {pagination.total} ulasan
            </p>
            {pagination.last_page > 1 && (
              <div className={styles.paginationControls}>
                <button
                  type="button"
                  className={styles.pageButton}
                  disabled={pagination.page <= 1}
                  onClick={() => setPage((current) => Math.max(1, current - 1))}
                >
                  Sebelumnya
                </button>
                <span className={styles.pageIndicator}>
                  Halaman {pagination.page} / {pagination.last_page}
                </span>
                <button
                  type="button"
                  className={styles.pageButton}
                  disabled={pagination.page >= pagination.last_page}
                  onClick={() =>
                    setPage((current) =>
                      Math.min(pagination.last_page, current + 1),
                    )
                  }
                >
                  Berikutnya
                </button>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
