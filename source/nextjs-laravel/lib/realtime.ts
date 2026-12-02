"use client";

import { useEffect, useRef, useState } from "react";
import { API_BASE_URL, apiRequest, getAccessToken } from "./api-client";

export function usePrivateRealtime(channelName: string | undefined, eventName: string, refresh: () => unknown) {
  const callback = useRef(refresh); callback.current = refresh;
  const [state, setState] = useState("connecting");
  useEffect(() => {
    if (!channelName) return;
    let disposed = false; let close: (() => void) | undefined;
    const controller = new AbortController(); setState("connecting");
    const update = () => { if (!disposed) Promise.resolve(callback.current()).catch(() => {}); };
    Promise.all([import("laravel-echo"), import("pusher-js"), apiRequest<{ key: string; host?: string; port: number; tls: boolean }>("/realtime/config", { signal: controller.signal })]).then(([{ default: Echo }, { default: Pusher }, config]) => {
      if (disposed) return;
      const echo = new Echo({ broadcaster: "reverb", Pusher, key: config.key, wsHost: config.host || window.location.hostname, wsPort: config.port, wssPort: config.port, forceTLS: config.tls, enabledTransports: ["ws", "wss"],
        authorizer: (channel: { name: string }) => ({ authorize: (socketId: string, done: (error: Error | null, data: { auth: string; channel_data?: string } | null) => void) => {
          fetch(`${API_BASE_URL}/broadcasting/auth`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json", Authorization: `Bearer ${getAccessToken()}` }, body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }), signal: controller.signal })
            .then(async response => { if (!response.ok) throw Error("Không thể xác thực phiên realtime."); return response.json(); }).then(data => done(null, data)).catch(error => { if (!disposed) { setState("offline"); done(error, null); } });
        } }),
      });
      const channel = echo.private(channelName).listen(`.${eventName}`, update);
      channel.subscribed(() => { if (!disposed) { setState("connected"); update(); } });
      channel.error(() => { if (!disposed) setState("offline"); });
      echo.connector.pusher.connection.bind("state_change", (change: { current: string }) => { if (!disposed && ["disconnected", "unavailable", "failed"].includes(change.current)) setState("offline"); });
      close = () => { echo.leave(channelName); echo.disconnect(); };
    }).catch(() => { if (!disposed) setState("offline"); });
    const poll = setInterval(() => { if (document.visibilityState === "visible") update(); }, 15000);
    return () => { disposed = true; controller.abort(); clearInterval(poll); close?.(); };
  }, [channelName, eventName]);
  return state;
}
