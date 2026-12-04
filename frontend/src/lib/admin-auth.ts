import {
  resolveRevalidationTargets,
  type RevalidationTargets,
} from "./cache-tags";

export interface AdminIdentity {
  id: number;
  name: string;
  email: string;
}

export interface AdminSession {
  token: string;
  expires_at: string;
  admin: AdminIdentity;
}

export class AdminApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
  ) {
    super(message);
    this.name = "AdminApiError";
  }
}

const LOCAL_SESSION_KEY = "galaxy-admin-session";
const TEMP_SESSION_KEY = "galaxy-admin-session-temporary";
const ADMIN_REQUEST_TIMEOUT_MS = 10_000;
// Multipart uploads carry a processed image, so they get a longer window on slow links.
const ADMIN_UPLOAD_TIMEOUT_MS = 60_000;

function getAdminApiBaseUrl(): string {
  const configuredUrl = process.env.NEXT_PUBLIC_API_URL?.trim();
  const baseUrl = (configuredUrl || "http://127.0.0.1:8000").replace(/\/+$/, "");

  return baseUrl.replace(/\/api$/i, "");
}

const MUTATION_METHODS = new Set(["POST", "PATCH", "PUT", "DELETE"]);
const REVALIDATE_TIMEOUT_MS = 15_000;

async function postRevalidateOnce(
  token: string,
  targets: RevalidationTargets,
): Promise<boolean> {
  const response = await fetch("/api/revalidate", {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({
      tags: targets.tags,
      paths: targets.paths,
    }),
    signal: AbortSignal.timeout(REVALIDATE_TIMEOUT_MS),
  });

  return response.ok;
}

async function triggerPublicRevalidation(
  token: string,
  targets: RevalidationTargets,
): Promise<void> {
  if (typeof window === "undefined") return;
  if (targets.tags.length === 0 && targets.paths.length === 0) return;

  let revalidated = false;
  for (let attempt = 0; attempt < 2; attempt++) {
    try {
      revalidated = await postRevalidateOnce(token, targets);
      if (revalidated) break;
    } catch {
      // Retry once in case lsnode was cold-starting after an idle exit.
    }

    if (attempt === 0) {
      await new Promise((resolve) => setTimeout(resolve, 400));
    }
  }

  if (!revalidated || targets.warmPaths.length === 0) return;

  // Immediately pull each affected ISR route after revalidateTag/revalidatePath
  // finishes flushing so the fresh HTML, RSC, and fetch-cache are persisted to
  // disk before an idle Node worker exit can clear in-memory tag state.
  await Promise.allSettled(
    targets.warmPaths.map((path) =>
      fetch(path, {
        method: "GET",
        cache: "no-store",
        headers: {
          "x-revalidate-warm": "1",
        },
        signal: AbortSignal.timeout(REVALIDATE_TIMEOUT_MS),
      }),
    ),
  );
}

export async function adminApiRequest<T>(
  endpoint: string,
  token?: string,
  options: RequestInit = {},
): Promise<T> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");

  if (token) {
    headers.set("Authorization", `Bearer ${token}`);
  }
  if (options.body && !(options.body instanceof FormData) && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }

  let response: Response;
  try {
    response = await fetch(`${getAdminApiBaseUrl()}${endpoint}`, {
      ...options,
      headers,
      signal: AbortSignal.timeout(
        options.body instanceof FormData
          ? ADMIN_UPLOAD_TIMEOUT_MS
          : ADMIN_REQUEST_TIMEOUT_MS,
      ),
    });
  } catch (reason) {
    if (reason instanceof Error && reason.name === "TimeoutError") {
      throw new Error("Server terlalu lama merespons. Periksa koneksi Anda, lalu coba lagi.");
    }
    if (reason instanceof TypeError) {
      throw new Error("Tidak dapat terhubung ke server API. Periksa koneksi Anda atau status layanan, lalu coba lagi.");
    }
    throw reason;
  }

  let payload: {
    data?: T;
    message?: string;
    errors?: Record<string, string[]>;
  } = {};
  try {
    payload = await response.json();
  } catch {
    if (response.ok) {
      throw new Error("Respons server tidak dapat dibaca.");
    }
  }

  if (!response.ok) {
    const validationMessage = payload.errors
      ? Object.values(payload.errors).flat().find((message) => message.trim())
      : undefined;
    throw new AdminApiError(
      validationMessage || payload.message || `Permintaan gagal (${response.status}).`,
      response.status,
    );
  }

  const method = (options.method ?? "GET").toUpperCase();
  if (token && MUTATION_METHODS.has(method)) {
    const targets = resolveRevalidationTargets(endpoint);
    await triggerPublicRevalidation(token, targets);
  }

  return payload.data as T;
}

export function getAdminSession(): AdminSession | null {
  if (typeof window === "undefined") return null;

  const serialized =
    window.sessionStorage.getItem(TEMP_SESSION_KEY) ||
    window.localStorage.getItem(LOCAL_SESSION_KEY);
  if (!serialized) return null;

  try {
    const session = JSON.parse(serialized) as AdminSession;
    if (
      typeof session.token !== "string" ||
      typeof session.expires_at !== "string" ||
      !session.admin ||
      typeof session.admin.id !== "number" ||
      typeof session.admin.name !== "string" ||
      typeof session.admin.email !== "string"
    ) {
      clearAdminSession();
      return null;
    }

    if (Date.parse(session.expires_at) <= Date.now()) {
      clearAdminSession();
      return null;
    }

    return session;
  } catch {
    clearAdminSession();
    return null;
  }
}

export function saveAdminSession(session: AdminSession, remember: boolean): void {
  clearAdminSession();
  const storage = remember ? window.localStorage : window.sessionStorage;
  const key = remember ? LOCAL_SESSION_KEY : TEMP_SESSION_KEY;
  storage.setItem(key, JSON.stringify(session));
}

export function clearAdminSession(): void {
  if (typeof window === "undefined") return;
  window.localStorage.removeItem(LOCAL_SESSION_KEY);
  window.sessionStorage.removeItem(TEMP_SESSION_KEY);
}
