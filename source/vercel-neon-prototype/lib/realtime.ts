"use client";
import { useEffect, useRef } from "react";
export function usePrivateRealtime(channel: string | undefined, event: string, refresh: () => unknown) {
  const callback = useRef(refresh); callback.current = refresh;
  useEffect(() => { if (!channel) return; const update = () => { if (document.visibilityState === "visible") Promise.resolve(callback.current()).catch(() => {}); }; const timer = setInterval(update, 6000); window.addEventListener("focus", update); return () => { clearInterval(timer); window.removeEventListener("focus", update); }; }, [channel, event]);
  return "connected";
}
