"use client";

import { FormEvent, useState } from "react";
import { ExternalLink, Save } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { StoreSettings, useAdminData } from "@/lib/admin-api";
import { AdminFeedback, AdminHeading, AdminLoading } from "./ui";

export function AdminSettings() {
  const { data, error, loading, refresh } = useAdminData<StoreSettings>("/admin/workspace/settings"); const [pending, setPending] = useState(false); const [actionError, setActionError] = useState<unknown>(null); const [success, setSuccess] = useState("");
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (pending) return; const values = Object.fromEntries(new FormData(event.currentTarget)); setPending(true); setActionError(null); setSuccess("");
    try { await apiRequest("/admin/workspace/settings", { method: "PUT", body: JSON.stringify(values) }); setSuccess("Đã lưu thông tin cửa hàng. Trang hỗ trợ sẽ hiển thị dữ liệu mới."); refresh(); } catch (error) { setActionError(error); } finally { setPending(false); }
  }
  return <main><AdminHeading title="Cài đặt cửa hàng" description="Cập nhật thông tin liên hệ và hướng dẫn tiếp nhận thiết bị." /><AdminFeedback error={error || actionError} success={success} />{loading && !data ? <AdminLoading /> : data && <div className="admin-settings-layout"><section className="admin-panel"><div className="admin-panel-heading"><div><h2>Thông tin chung</h2><p>Thông tin này được hiển thị cho khách tại trung tâm trợ giúp.</p></div></div><form key={JSON.stringify(data)} onSubmit={submit} className="admin-form admin-panel-body"><label>Tên cửa hàng<input name="store_name" defaultValue={data.store_name} required maxLength={100} /></label><div className="admin-form-grid"><label>Email hỗ trợ<input name="support_email" type="email" defaultValue={data.support_email || ""} maxLength={255} /></label><label>Số điện thoại hỗ trợ<input name="support_phone" type="tel" defaultValue={data.support_phone || ""} maxLength={30} /></label></div><label>Địa chỉ tiếp nhận thiết bị<textarea name="drop_off_address" defaultValue={data.drop_off_address || ""} maxLength={2000} rows={3} placeholder="Nhập địa chỉ nhận máy thực tế và giờ tiếp nhận" /></label><label>Hướng dẫn đóng gói<textarea name="packing_instructions" defaultValue={data.packing_instructions || ""} maxLength={4000} rows={5} /></label><button className="btn-primary" disabled={pending}><Save size={17} />{pending ? "Đang lưu…" : "Lưu cài đặt"}</button></form></section><aside><section className="admin-panel"><div className="admin-panel-heading"><h2>Quyền truy cập</h2></div><div className="admin-panel-body admin-permission-summary"><h3>Quản trị viên</h3><p>Đơn hàng, sản phẩm, kho, nhân sự, chi trả, hoàn hàng và cài đặt.</p><h3>Kiểm định viên</h3><p>Tiếp nhận thiết bị, ghi biên bản kiểm định, báo giá và chuyển hoàn.</p><h3>Khách hàng</h3><p>Mua thiết bị, tạo yêu cầu thu mua và theo dõi hỗ trợ sau mua.</p></div></section><a className="admin-text-link mt-5" href="/support" target="_blank" rel="noopener noreferrer">Xem trung tâm trợ giúp<ExternalLink size={15} /></a></aside></div>}</main>;
}
