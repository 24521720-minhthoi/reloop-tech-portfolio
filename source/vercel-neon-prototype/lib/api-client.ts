export const API_BASE_URL = (process.env.NEXT_PUBLIC_API_URL || "/api").replace(/\/$/, "");

export class ApiError extends Error {
  constructor(message: string, public status: number) {
    super(message);
    this.name = "ApiError";
  }
}

export function loginUrl(returnTo: string): string {
  return `/login?next=${encodeURIComponent(returnTo)}`;
}

export function safeReturnTo(value: string | null): string {
  return value?.startsWith("/") && !value.startsWith("//") && !value.includes("\\") ? value : "/";
}

export type AccountProfile = { user_id: string; full_name: string; email: string; phone: string | null; status: string; roles: string[] };
type AuthSession = {
  access_token: string;
  user: AccountProfile;
};

function saveSession(data: AuthSession) {
  window.localStorage.setItem("reloop_access_token", data.access_token);
  window.localStorage.setItem("reloop_user", JSON.stringify(data.user));
  window.dispatchEvent(new Event("reloop:auth"));
  return data;
}

export function updateStoredProfile(user: AccountProfile) {
  window.localStorage.setItem("reloop_user", JSON.stringify(user));
  window.dispatchEvent(new Event("reloop:auth"));
}

type ApiEnvelope<T> = {
  success: boolean;
  message: string;
  data: T;
  errors: Record<string, string[]> | null;
};

let visitorReady: Promise<{authenticated:boolean;mode:string}> | undefined;
function prepareVisitor() {
  if (!visitorReady) visitorReady = fetch(`${API_BASE_URL}/demo/identity`, {
    cache: "no-store", credentials: "same-origin", signal: AbortSignal.timeout(45000),
  }).then(async response => {
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload?.success) throw new ApiError(payload?.message || "Chưa thể mở không gian trải nghiệm. Vui lòng thử lại.", response.status);
    return payload.data;
  }).catch(error => { visitorReady = undefined; throw error; });
  return visitorReady;
}

export function getAccessToken(): string | null {
  if (typeof window === "undefined") return null;
  return window.localStorage.getItem("reloop_access_token");
}

export async function apiRequest<T>(
  path: string,
  options: RequestInit = {},
): Promise<T> {
  if (typeof window !== "undefined") {
    if (path === "/demo/identity" && (!options.method || options.method === "GET")) return await prepareVisitor() as T;
    await prepareVisitor();
  }
  const token = getAccessToken();
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.body && !(options.body instanceof FormData) && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }
  if (token) headers.set("Authorization", `Bearer ${token}`);

  let response: Response;
  try {
    response = await fetch(`${API_BASE_URL}${path}`, {
      cache: "no-store",
      ...options,
      headers,
      signal: options.signal ?? AbortSignal.timeout(45000),
    });
  } catch (error) {
    if (options.signal?.aborted) throw error;
    throw new ApiError("Không thể kết nối máy chủ. Vui lòng thử lại sau.", 0);
  }
  const payload = (await response.json().catch(() => null)) as ApiEnvelope<T> | null;

  if (!response.ok || !payload?.success) {
    if (response.status === 401 && typeof window !== "undefined" && token === getAccessToken()) {
      window.localStorage.removeItem("reloop_access_token");
      window.localStorage.removeItem("reloop_user");
      window.dispatchEvent(new Event("reloop:auth"));
    }
    const detail = payload?.errors ? Object.values(payload.errors).flat().join(" ") : "";
    throw new ApiError(detail || payload?.message || (response.status === 429 ? "Bạn thao tác quá nhanh. Vui lòng chờ một lúc rồi thử lại." : response.status >= 500 ? "Máy chủ tạm thời chưa sẵn sàng. Vui lòng thử lại sau." : "Không thể kết nối máy chủ ReLoop."), response.status);
  }

  return payload.data;
}

export async function login(email: string, password: string) {
  const data = await apiRequest<AuthSession>("/auth/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });

  return saveSession(data);
}

export async function register(input: { full_name: string; email: string; phone?: string; password: string; password_confirmation: string }) {
  const data = await apiRequest<AuthSession>("/auth/register", { method: "POST", body: JSON.stringify(input) });
  return saveSession(data);
}

export async function logout(): Promise<void> {
  if (typeof window === "undefined") return;
  if (getAccessToken()) await apiRequest("/auth/logout", { method: "POST" });
  window.localStorage.removeItem("reloop_access_token");
  window.localStorage.removeItem("reloop_user");
  window.dispatchEvent(new Event("reloop:auth"));
}
