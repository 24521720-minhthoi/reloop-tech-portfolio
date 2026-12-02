"use client";

import { useEffect, useState } from "react";
import { apiRequest } from "@/lib/api-client";
import { ShippingAddress } from "@/lib/shop-api";

type Area = { id: number; name: string };
export function GhnAddressFields({ value, onChange }: { value: ShippingAddress; onChange: (value: ShippingAddress) => void }) {
  const [provinces, setProvinces] = useState<Area[]>([]);
  const [wards, setWards] = useState<{ province: number; rows: Area[] }>();
  const [error, setError] = useState("");
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    const controller = new AbortController(); setError("");
    apiRequest<Area[]>("/buyer/shipping/addresses", { signal: controller.signal }).then(setProvinces)
      .catch(error => { if (!controller.signal.aborted) setError(error.message); });
    return () => controller.abort();
  }, [revision]);
  useEffect(() => {
    if (!value.province_id) return;
    const controller = new AbortController(); const province = value.province_id; setError("");
    apiRequest<Area[]>(`/buyer/shipping/addresses?province_id=${province}`, { signal: controller.signal })
      .then(rows => setWards({ province, rows })).catch(error => { if (!controller.signal.aborted) setError(error.message); });
    return () => controller.abort();
  }, [value.province_id, revision]);
  const rows = wards && wards.province === value.province_id ? wards.rows : [];
  return <>
    <label>Tỉnh / Thành phố<select name="province" required value={value.province_id || ""} onChange={event => {
      const selected = provinces.find(row => row.id === Number(event.target.value));
      onChange({ ...value, province_id: selected?.id, province: selected?.name || "", ward_id: undefined, ward: "" });
    }}><option value="">{provinces.length ? "Chọn tỉnh / thành phố" : "Đang tải danh mục GHN…"}</option>{provinces.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}</select></label>
    <label>Phường / Xã<select name="ward" required disabled={!value.province_id || !rows.length} value={value.ward_id || ""} onChange={event => {
      const selected = rows.find(row => row.id === Number(event.target.value)); onChange({ ...value, ward_id: selected?.id, ward: selected?.name || "" });
    }}><option value="">{!value.province_id ? "Chọn tỉnh / thành phố trước" : !rows.length ? "Đang tải phường / xã…" : "Chọn phường / xã"}</option>{rows.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}</select></label>
    {error && <div role="alert" className="checkout-full"><p>{error}</p><button type="button" className="checkout-text-button" onClick={() => setRevision(value => value + 1)}>Thử tải lại danh mục</button></div>}
  </>;
}
