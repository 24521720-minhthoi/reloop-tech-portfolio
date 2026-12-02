"use client";

import Link from "next/link";
import { ApiError, loginUrl } from "@/lib/api-client";

export function ShopNotice({ error, returnTo }: { error: unknown; returnTo: string }) {
  if (!error) return null;
  return <div role="alert" className="my-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
    {error instanceof Error ? error.message : "Không thể tải dữ liệu. Vui lòng thử lại."}
    {error instanceof ApiError && error.status === 401 && <Link className="ml-2 font-bold underline" href={loginUrl(returnTo)}>Đăng nhập để tiếp tục</Link>}
  </div>;
}
