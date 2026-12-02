"use client";

import { useEffect, useState } from "react";

export const isStaff = (roles: string[]) => roles.some(role => role === "ADMIN" || role === "INSPECTOR");
export const staffHome = (roles: string[]) => roles.includes("ADMIN") ? "/admin" : roles.includes("INSPECTOR") ? "/operations/trade-in" : "/";

export function useStaffSession() {
  const [staff, setStaff] = useState(false);
  useEffect(() => {
    const refresh = () => { try { setStaff(isStaff(JSON.parse(localStorage.getItem("reloop_user") || "{}").roles || [])); } catch { setStaff(false); } };
    refresh(); window.addEventListener("reloop:auth", refresh);
    return () => window.removeEventListener("reloop:auth", refresh);
  }, []);
  return staff;
}
