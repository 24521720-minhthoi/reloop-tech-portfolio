"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { ChevronLeft, ChevronRight, Expand, X } from "lucide-react";
import { DeviceArt } from "./device-art";

export function ProductGallery({ name, imageUrl, galleryUrls }: { name: string; imageUrl?: string; galleryUrls?: string[] }) {
  const images = useMemo(() => [...new Set([imageUrl, ...(galleryUrls || [])].filter((url): url is string => typeof url === "string" && /^(https?:\/\/|\/(?:images|storage\/product-photos)\/)/i.test(url)))], [imageUrl, galleryUrls]);
  const [selected, setSelected] = useState(0);
  const [expanded, setExpanded] = useState(false);
  const dialog = useRef<HTMLDivElement>(null);
  const opener = useRef<HTMLButtonElement>(null);
  const active = selected < images.length ? selected : 0;
  const current = images[active];
  const count = images.length;
  const move = (delta: number) => setSelected(value => count ? ((value < count ? value : 0) + delta + count) % count : 0);

  useEffect(() => { setSelected(0); setExpanded(false); }, [imageUrl, galleryUrls]);
  useEffect(() => {
    if (!expanded) return;
    const previousFocus = document.activeElement as HTMLElement | null;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    dialog.current?.querySelector<HTMLButtonElement>("button")?.focus();
    const keyboard = (event: KeyboardEvent) => {
      if (event.key === "Escape") { event.preventDefault(); setExpanded(false); }
      if (event.key === "ArrowLeft" || event.key === "ArrowRight") { event.preventDefault(); move(event.key === "ArrowLeft" ? -1 : 1); }
      if (event.key === "Tab") {
        const buttons = [...(dialog.current?.querySelectorAll<HTMLButtonElement>("button:not([disabled])") || [])];
        const first = buttons[0]; const last = buttons[buttons.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
      }
    };
    window.addEventListener("keydown", keyboard);
    return () => { document.body.style.overflow = previousOverflow; window.removeEventListener("keydown", keyboard); (opener.current?.isConnected ? opener.current : previousFocus?.isConnected ? previousFocus : null)?.focus(); };
  }, [expanded, count]);

  return <section className="product-media" aria-label={`Ảnh ${name}`}>
    <div className="product-detail-gallery">
      {count ? <>
        <button ref={opener} type="button" className="product-gallery-open" aria-label={`Phóng to ảnh ${active + 1} của ${name}`} onClick={() => setExpanded(true)}><DeviceArt name={`${name} — ảnh ${active + 1}`} imageUrl={current} /><span className="product-gallery-expand"><Expand size={17} />Phóng to</span></button>
        {count > 1 && <><button type="button" className="product-gallery-arrow is-prev" aria-label="Ảnh trước" onClick={() => move(-1)}><ChevronLeft size={23} /></button><button type="button" className="product-gallery-arrow is-next" aria-label="Ảnh tiếp theo" onClick={() => move(1)}><ChevronRight size={23} /></button></>}
        <span className="product-gallery-counter" aria-live="polite" aria-atomic="true">{active + 1} / {count}</span>
      </> : <DeviceArt name={name} />}
    </div>
    {count > 1 && <div className="product-gallery-thumbnails" role="group" aria-label="Chọn ảnh sản phẩm">{images.map((url, index) => <button type="button" key={url} aria-label={`Xem ảnh ${index + 1}`} aria-pressed={active === index} onClick={() => setSelected(index)}><DeviceArt name={`${name} — ảnh thu nhỏ ${index + 1}`} imageUrl={url} /></button>)}</div>}
    {count > 0 && <p className="product-gallery-caption">Chọn ảnh để xem chi tiết. Bấm ảnh chính để phóng to.</p>}
    {expanded && <div className="product-gallery-backdrop" onClick={() => setExpanded(false)}>
      <div ref={dialog} role="dialog" aria-modal="true" aria-label={`Xem ảnh ${name}`} className="product-gallery-dialog" onClick={event => event.stopPropagation()}>
        <header><div><strong>{name}</strong><span aria-live="polite">Ảnh {active + 1} / {count}</span></div><button type="button" aria-label="Đóng ảnh phóng to" onClick={() => setExpanded(false)}><X size={25} /></button></header>
        <div className="product-gallery-large"><DeviceArt name={`${name} — ảnh ${active + 1}`} imageUrl={current} />{count > 1 && <><button type="button" className="product-gallery-arrow is-prev" aria-label="Ảnh trước" onClick={() => move(-1)}><ChevronLeft size={26} /></button><button type="button" className="product-gallery-arrow is-next" aria-label="Ảnh tiếp theo" onClick={() => move(1)}><ChevronRight size={26} /></button></>}</div>
        {count > 1 && <div className="product-gallery-thumbnails" role="group" aria-label="Chọn ảnh phóng to">{images.map((url, index) => <button type="button" key={url} aria-label={`Xem ảnh ${index + 1}`} aria-pressed={active === index} onClick={() => setSelected(index)}><DeviceArt name={`Ảnh thu nhỏ ${index + 1}`} imageUrl={url} /></button>)}</div>}
      </div>
    </div>}
  </section>;
}
