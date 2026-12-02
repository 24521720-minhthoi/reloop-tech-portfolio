"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { ChevronDown, MessageSquare, RefreshCw } from "lucide-react";
import Link from "next/link";
import { apiRequest } from "@/lib/api-client";
import { ChatRoom, mergeMessages, ThreadMessage } from "@/lib/community";
import { usePrivateRealtime } from "@/lib/realtime";
import { MessageComposer, MessageThread } from "./thread";
import { ShopNotice } from "../shop-notice";
import { FilePicker, MediaGallery } from "./media";
import { MediaFile } from "@/lib/community";

function OpenChat({ id, staff }: { id: string; staff: boolean }) {
  const [room, setRoom] = useState<ChatRoom>(); const [messages, setMessages] = useState<ThreadMessage[]>([]); const [error, setError] = useState<unknown>(null); const [older, setOlder] = useState(false); const cursor = useRef(0); const mounted = useRef(true);
  const refresh = useCallback(async () => {
    try { const result = await apiRequest<{ room: ChatRoom; messages: ThreadMessage[]; has_more: boolean }>(`/inspection-chat/${id}${cursor.current ? `?after=${cursor.current}` : ""}`);
      if (!mounted.current) return; setRoom(result.room); setError(null); setMessages(previous => mergeMessages(previous, result.messages));
      if (!cursor.current) setOlder(result.has_more); cursor.current = Math.max(cursor.current, ...result.messages.map(message => message.id), 0);
      if (result.has_more && result.messages.length === 100) setTimeout(refresh, 0);
    } catch (error) { if (mounted.current) setError(error); }
  }, [id]);
  useEffect(() => { mounted.current = true; refresh(); return () => { mounted.current = false; }; }, [refresh]);
  const connection = usePrivateRealtime(room?.channel, "InspectionChatMessageSent", refresh);
  useEffect(() => {
    const ping = () => { if (document.visibilityState === "visible") apiRequest<ChatRoom>(`/inspection-chat/${id}/heartbeat`, { method: "POST", body: JSON.stringify({ last_read_id: cursor.current }) }).then(setRoom).catch(() => {}); };
    ping(); const timer = setInterval(ping, 25000); return () => clearInterval(timer);
  }, [id]);
  const waiting = room && !room.inspector && !room.closed && !room.writable;
  return <div className="inspection-chat-panel">
    <div className="support-chat-person"><span className="admin-avatar">{room?.inspector?.full_name.slice(0, 1) || "R"}</span><div><strong>{room?.inspector?.full_name || "Chờ phân công kỹ thuật viên"}</strong><span>{room?.inspector ? room.inspector.online ? "Đang trực tuyến trong hồ sơ" : "Hiện chưa trực tuyến trong hồ sơ" : "Chưa có kỹ thuật viên phụ trách phiên chat"}</span></div><span className={`support-connection ${connection === "connected" ? "is-connected" : ""}`} title="Trạng thái kết nối nhận cập nhật; quyền gửi tin phụ thuộc tiến trình kiểm định">{connection === "connected" ? "Realtime: đã kết nối" : connection === "connecting" ? "Realtime: đang kết nối" : "Realtime: đang kết nối lại"}</span></div>
    <ShopNotice error={error} returnTo={`/trade-in/requests/${id}`} />
    {connection === "offline" && <p className="support-connection-note">Kết nối trực tiếp đang gián đoạn. Tin nhắn vẫn được lưu và kiểm tra cập nhật định kỳ.</p>}
    {older && <button className="support-load-older" onClick={async () => { try { const result = await apiRequest<{ messages: ThreadMessage[]; has_more: boolean }>(`/inspection-chat/${id}?before=${messages[0].id}`); setMessages(previous => mergeMessages(previous, result.messages)); setOlder(result.has_more); } catch (error) { setError(error); } }}>Xem tin nhắn trước</button>}
    {waiting && !messages.length ? <div className="support-chat-waiting" role="status"><strong>Chat chưa mở</strong><p>{room.state_message}</p>{staff ? <><p>Xác nhận giao nhận thực tế, sau đó chọn kỹ thuật viên và bấm “Bắt đầu kiểm định & mở chat”.</p><Link className="btn-secondary" href={`/operations/trade-in?request=${room.request_id}`}>Mở hồ sơ vận hành</Link></> : <><p>Bạn không cần thao tác để mở chat. Nếu cần hỗ trợ trước khi gửi máy, hãy liên hệ cửa hàng.</p><Link className="btn-secondary" href="/support">Thông tin liên hệ ReLoop</Link></>}</div> : <MessageThread messages={messages} viewerId={room?.viewer_id || ""} />}
    {room?.writable && <p className="support-connection-note">Chat dùng để giải thích kiểm định và trao đổi về giá. {staff ? "Điều chỉnh giá cần quản trị viên phát hành báo giá mới; khách xác nhận trên báo giá chính thức." : <><Link className="store-text-link" href={`/trade-in/requests/${room.request_id}#trade-in-quote-${room.request_id}`}>Xem báo giá & xác nhận bán</Link>. Tin nhắn trong chat chưa phải xác nhận giao dịch.</>}</p>}
    {!waiting && <MessageComposer endpoint={`/inspection-chat/${id}/messages`} writable={room?.writable || false} closedText={room?.state_message || "Đang kiểm tra phiên trao đổi…"} quickReplies={!staff} onSent={message => { cursor.current = Math.max(cursor.current, message.id); setMessages(previous => mergeMessages(previous, [message])); refresh(); }} />}
  </div>;
}

export function InspectionChat({ requestId, staff = false }: { requestId: string; staff?: boolean }) {
  const [open, setOpen] = useState(false);
  return <section id={`inspection-chat-${requestId}`} className="inspection-chat"><button className="inspection-chat-toggle" onClick={() => setOpen(!open)} aria-expanded={open}><MessageSquare size={21} /><div><strong>Trao đổi về kiểm định & báo giá</strong><span>{staff ? "Trả lời khách, giải thích kết quả và bổ sung bằng chứng" : "Hỏi người phụ trách về tình trạng máy và giá thu mua"}</span></div><ChevronDown size={18} className={open ? "rotate-180" : ""} /></button>{open && <OpenChat key={requestId} id={requestId} staff={staff} />}</section>;
}

export function InspectionEvidence({ requestId }: { requestId: string }) {
  const [items, setItems] = useState<{ id: number; note: string; attachments: MediaFile[] }[]>([]); const [files, setFiles] = useState<File[]>([]); const [note, setNote] = useState(""); const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null);
  const load = useCallback(() => apiRequest<typeof items>(`/inspection-chat/${requestId}/evidence`).then(setItems).catch(setError), [requestId]);
  useEffect(() => { load(); }, [load]);
  return <section className="admin-panel"><div className="admin-panel-heading"><h2>Tư liệu kiểm định & đóng gói</h2><button aria-label="Cập nhật tư liệu" onClick={load}><RefreshCw size={16} /></button></div><div className="admin-panel-body"><p className="admin-muted">Lưu ảnh/video thực tế để đối chiếu khi phát sinh tranh chấp. Tệp chỉ được mở bởi người có quyền trên hồ sơ.</p><ShopNotice error={error} returnTo="/operations/trade-in" />{items.map(item => <div className="inspection-proof" key={item.id}><p>{item.note}</p><MediaGallery files={item.attachments} /></div>)}<form className="admin-form mt-5" onSubmit={async event => { event.preventDefault(); if (pending || !files.length) return; setPending(true); setError(null); const data = new FormData(); data.set("note", note); files.forEach(file => data.append("attachments[]", file)); try { await apiRequest(`/inspection-chat/${requestId}/evidence`, { method: "POST", body: data }); setFiles([]); setNote(""); load(); } catch (error) { setError(error); } finally { setPending(false); } }}><label>Ghi chú tư liệu<textarea value={note} minLength={5} maxLength={2000} required onChange={event => setNote(event.target.value)} /></label><FilePicker files={files} setFiles={setFiles} sizeMb={20} disabled={pending} /><button className="btn-secondary" disabled={pending || !files.length}>{pending ? "Đang lưu…" : "Lưu tư liệu kiểm định"}</button></form></div></section>;
}
