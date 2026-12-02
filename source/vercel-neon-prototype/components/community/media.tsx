"use client";

import { useEffect, useRef, useState } from "react";
import { FileImage, Film, LoaderCircle, Paperclip, X } from "lucide-react";
import { API_BASE_URL, getAccessToken } from "@/lib/api-client";
import { MediaFile } from "@/lib/community";

function MediaPreview({ file }: { file: MediaFile }) {
  const box = useRef<HTMLDivElement>(null); const dialog = useRef<HTMLDialogElement>(null);
  const [source, setSource] = useState(""); const [error, setError] = useState(""); const [loading, setLoading] = useState(false); const [visible, setVisible] = useState(false);
  const video = file.mime.startsWith("video/");
  useEffect(() => {
    if (!box.current) return;
    const observer = new IntersectionObserver(entries => { if (entries.some(entry => entry.isIntersecting)) { setVisible(true); observer.disconnect(); } }, { rootMargin: "100px" });
    observer.observe(box.current); return () => observer.disconnect();
  }, []);
  useEffect(() => {
    if (!visible || video) return;
    const controller = new AbortController(); let url = "";
    setLoading(true); setError("");
    fetch(`${API_BASE_URL}${file.url}`, { headers: { ...(getAccessToken() ? { Authorization: `Bearer ${getAccessToken()}` } : {}) }, signal: controller.signal, cache: "no-store" })
      .then(async response => { if (!response.ok) throw Error("Không thể mở tệp hoặc bạn chưa có quyền xem."); return response.blob(); })
      .then(blob => { if (!controller.signal.aborted) { url = URL.createObjectURL(blob); setSource(url); } }).catch(error => { if (!controller.signal.aborted) setError(error.message); }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); if (url) URL.revokeObjectURL(url); };
  }, [file.url, visible, video]);
  useEffect(() => () => { if (video && source) URL.revokeObjectURL(source); }, [source, video]);
  async function open() {
    if (video && !source) {
      setLoading(true); setError("");
      try { const response = await fetch(`${API_BASE_URL}${file.url}`, { headers: { Authorization: `Bearer ${getAccessToken() || ""}` }, cache: "no-store" }); if (!response.ok) throw Error("Không thể mở video."); setSource(URL.createObjectURL(await response.blob())); } catch (error) { setError(error instanceof Error ? error.message : "Không thể mở tệp."); } finally { setLoading(false); }
    }
    dialog.current?.showModal();
  }
  return <div ref={box} className="support-media-item"><button type="button" aria-label={`Xem ${file.name}`} onClick={open} disabled={loading || (!video && !source)}>{source && !video ? <img src={source} alt={file.name} loading="lazy" /> : loading ? <LoaderCircle className="animate-spin" size={22} /> : video ? <Film size={26} /> : <FileImage size={24} />}{video && <span>Video</span>}</button><small title={file.name}>{file.name}</small>{error && <p role="alert">{error}</p>}<dialog ref={dialog} className="support-lightbox" onClick={event => { if (event.target === event.currentTarget) dialog.current?.close(); }} onClose={() => dialog.current?.querySelector("video")?.pause()}><button className="support-lightbox-close" onClick={() => dialog.current?.close()} aria-label="Đóng xem tệp"><X size={23} /></button>{source && (video ? <video src={source} controls playsInline /> : <img src={source} alt={file.name} />)}<p>{file.name}</p></dialog></div>;
}

export function MediaGallery({ files }: { files: MediaFile[] }) { return files.length ? <div className="support-media-gallery">{files.map(file => <MediaPreview key={file.url} file={file} />)}</div> : null; }

export function FilePicker({ files, setFiles, max = 3, sizeMb = 10, disabled = false, label = "Đính kèm ảnh / video" }: { files: File[]; setFiles: (files: File[]) => void; max?: number; sizeMb?: number; disabled?: boolean; label?: string }) {
  const [error, setError] = useState("");
  return <div className="support-file-picker"><label className="support-attach-button"><Paperclip size={17} />{label}<input aria-label={label} type="file" multiple value="" disabled={disabled} accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" onChange={event => {
    const chosen = [...files, ...Array.from(event.target.files || [])];
    if (chosen.length > max || chosen.some(file => file.size > sizeMb * 1024 * 1024)) { setError(`Tối đa ${max} tệp, mỗi tệp không quá ${sizeMb} MB.`); return; }
    setError(""); setFiles(chosen);
  }} /></label><span className="support-upload-hint">Tối đa {max} tệp · {sizeMb} MB/tệp</span>{files.length > 0 && <ul>{files.map((file, index) => <li key={`${file.name}-${index}`}><span>{file.name}</span><button type="button" disabled={disabled} aria-label={`Bỏ tệp ${file.name}`} onClick={() => setFiles(files.filter((_, i) => i !== index))}><X size={14} /></button></li>)}</ul>}{error && <p role="alert" className="support-error">{error}</p>}</div>;
}
