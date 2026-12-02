"use client";

import { useState } from "react";
import { ImageOff } from "lucide-react";

export function deviceType(name = ""): "phone" | "laptop" | "tablet" | "watch" | "camera" {
  if (/macbook|laptop|notebook|thinkpad|zenbook|xps|máy tính xách tay/i.test(name)) return "laptop";
  if (/ipad|tablet|tab |máy tính bảng/i.test(name)) return "tablet";
  if (/watch|đồng hồ/i.test(name)) return "watch";
  if (/camera|canon|nikon|fujifilm|máy ảnh/i.test(name)) return "camera";
  return "phone";
}

export function DeviceArt({ name, imageUrl }: { name: string; imageUrl?: string }) {
  const [failedSource, setFailedSource] = useState<string>();
  const validSource = imageUrl && /^(https?:\/\/|\/(?!\/))/.test(imageUrl);
  if (validSource && failedSource !== imageUrl) {
    return <img src={imageUrl} alt={name} className="product-photo" loading="lazy" onError={() => setFailedSource(imageUrl)} />;
  }
  return (
    <div className="product-photo-placeholder" role="img" aria-label={`Chưa có ảnh chụp ${name}`}>
      <ImageOff size={26} strokeWidth={1.1} aria-hidden="true" />
      <span>Ảnh sản phẩm đang cập nhật</span>
    </div>
  );
}
