"use client";

import { FormEvent, useEffect, useRef, useState } from "react";
import { Send } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { senderRoles, ThreadMessage } from "@/lib/community";
import { dateTime } from "@/lib/admin-api";
import { MediaGallery, FilePicker } from "./media";
import { ShopNotice } from "../shop-notice";

export function MessageThread({ messages, viewerId }: { messages: ThreadMessage[]; viewerId: string }) {
  const viewport = useRef<HTMLDivElement>(null); const nearBottom = useRef(true);
  useEffect(() => { if (nearBottom.current && viewport.current) viewport.current.scrollTop = viewport.current.scrollHeight; }, [messages.length]);
  return <div ref={viewport} className="support-message-history" role="log" aria-label="Lịch sử trao đổi" aria-live="polite" onScroll={event => { const e = event.currentTarget; nearBottom.current = e.scrollHeight - e.scrollTop - e.clientHeight < 100; }}>{messages.length ? messages.map(message => <article key={message.id} className={`support-message ${message.sender_id === viewerId ? "is-mine" : ""}`}><div className="support-message-author"><strong>{message.sender_name}</strong><span>{senderRoles[message.sender_role] || message.sender_role}</span></div>{message.body && <p>{message.body}</p>}<MediaGallery files={message.attachments} /><time>{dateTime(message.created_at)}</time></article>) : <div className="support-thread-empty">Chưa có tin nhắn. Bắt đầu trao đổi về hồ sơ tại đây.</div>}</div>;
}

export function MessageComposer({ endpoint, writable, onSent, quickReplies = false, closedText = "Hồ sơ đã kết thúc. Bạn có thể xem lại lịch sử." }: { endpoint: string; writable: boolean; onSent: (message: ThreadMessage) => void; quickReplies?: boolean; closedText?: string }) {
  const [body, setBody] = useState(""); const [files, setFiles] = useState<File[]>([]); const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null);
  const clientId = useRef(""); const busy = useRef(false); const form = useRef<HTMLFormElement>(null);
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy.current || !writable || (!body.trim() && !files.length)) return;
    busy.current = true; setPending(true); setError(null);
    clientId.current ||= crypto.randomUUID();
    const payload = new FormData(); payload.set("client_id", clientId.current); payload.set("body", body.trim()); files.forEach(file => payload.append("attachments[]", file));
    try { const result = await apiRequest<ThreadMessage>(endpoint, { method: "POST", body: payload }); onSent(result); setBody(""); setFiles([]); clientId.current = ""; }
    catch (error) { setError(error); } finally { busy.current = false; setPending(false); }
  }
  if (!writable) return <p className="support-chat-closed">{closedText}</p>;
  return <form ref={form} className="support-composer" onSubmit={submit}><ShopNotice error={error} returnTo={typeof window !== "undefined" ? window.location.pathname : "/"} />{quickReplies && <div className="support-quick-replies">{["Gửi tôi xem ảnh vết trầy", "Pin thực tế bao nhiêu %?", "Nhờ giải thích các khoản điều chỉnh giá"].map(text => <button key={text} type="button" disabled={pending} onClick={() => { setBody(text); clientId.current = ""; }}>{text}</button>)}</div>}<label className="sr-only" htmlFor={`message-${endpoint}`}>Nội dung tin nhắn</label><textarea id={`message-${endpoint}`} aria-label="Nội dung tin nhắn" placeholder="Nhập nội dung trao đổi…" value={body} maxLength={4000} disabled={pending} onChange={event => { setBody(event.target.value); clientId.current = ""; }} onKeyDown={event => { if (event.key === "Enter" && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); form.current?.requestSubmit(); } }} /><div className="support-composer-bottom"><FilePicker files={files} setFiles={files => { setFiles(files); clientId.current = ""; }} disabled={pending} /><button className="btn-primary" disabled={pending || (!body.trim() && !files.length)}><Send size={16} />{pending ? "Đang gửi…" : "Gửi"}</button></div></form>;
}
