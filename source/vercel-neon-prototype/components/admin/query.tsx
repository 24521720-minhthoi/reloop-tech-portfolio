"use client";

import { FormEvent, ReactNode } from "react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Search } from "lucide-react";

export function useAdminQuery() {
  const params = useSearchParams(); const router = useRouter(); const pathname = usePathname();
  function set(values: Record<string, string>) {
    const next = new URLSearchParams(params.toString());
    if (!("page" in values)) next.delete("page");
    Object.entries(values).forEach(([key, value]) => value ? next.set(key, value) : next.delete(key));
    router.replace(`${pathname}?${next}`, { scroll: false });
  }
  return { params, set, query: params.toString() };
}

export function TableFilters({ query, set, children, placeholder = "Tìm kiếm…" }: { query: string; set: (values: Record<string, string>) => void; children?: ReactNode; placeholder?: string }) {
  function search(event: FormEvent<HTMLFormElement>) { event.preventDefault(); set({ q: String(new FormData(event.currentTarget).get("q") || "") }); }
  return <div className="admin-filters"><form onSubmit={search} className="admin-table-search"><Search size={18} /><input key={query} aria-label={placeholder} name="q" defaultValue={query} placeholder={placeholder} /><button type="submit">Tìm</button></form><div className="admin-filter-selects">{children}</div></div>;
}
