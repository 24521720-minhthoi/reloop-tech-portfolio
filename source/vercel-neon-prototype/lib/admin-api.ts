"use client";

import { useCallback, useEffect, useState } from "react";
import { apiRequest } from "./api-client";

export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number; per_page: number; from: number | null; to: number | null };
export type AdminUser = { user_id: string; full_name: string; email: string; phone?: string; status: string; created_at: string; roles: { role_code: string; role_name: string }[]; orders_count?: number; trade_in_requests_count?: number };
export type Fulfillment = { status: string; carrier?: string; tracking_code?: string; recipient_name?: string; recipient_phone?: string; delivery_address?: string; events: { status: string; note: string; actor: string; at: string }[] };
export type AdminOrder = { wallet_applied?: number; shipping_address?: import("./shop-api").ShippingAddress | null; contact_email?: string; shipping_method?: string; shipping_fee?: number | string; customer_note?: string; payment_method?: string; order_id: string; cancellation?: import("./order-cancellations").OrderCancellation | null; status: string; total_amount: string | number; created_at: string; buyer?: AdminUser; items_count?: number; fulfillment?: Fulfillment | null; items?: { order_item_id: string; product_name: string; unit_price: number; serial_number?: string; grade?: string; device_passport_code?: string }[]; payments?: { payment_id: string; status: string; total_amount: number; transactions: { transaction_id: string; transaction_code: string; status: string; provider?: string }[] }[] };
export type AdminProduct = { listing_id: string; device_unit_id: string; title: string; price: number | string; status: string; image_url?: string; description?: string; grade_label_vn: string; device_unit?: { product_model?: { model_name: string; brand?: { name: string }; category?: { name: string } } }; created_at: string };
export type AdminDevice = { device_unit_id: string; physical_status: string; ownership_status: string; created_at: string; product_model?: { model_name: string; brand?: { name: string } }; identifiers: { serial_number?: string; imei?: string }[]; passport?: { status: string; versions: { version_number: number; snapshot_data: { grade?: string; grade_code?: string; acquired_price?: number; device_passport_code?: string }; status: string }[] }; listings: AdminProduct[] };
export type Catalog = { models: { model_id: number; model_name: string; device_units_count: number; brand?: { name: string }; category?: { name: string } }[]; brands: { brand_id: number; name: string }[]; categories: { category_id: number; name: string }[]; roles: { role_code: string; role_name: string }[] };
export type Overview = { days: number; revenue: number; refunds: number; net_revenue: number; average_order: number; paid_orders: number; total_orders: number; total_customers: number; active_listings: number; stock_devices: number; tasks: { unfulfilled_orders: number; pending_payouts: number; awaiting_inspection: number; pending_intake: number; pending_returns: number }; daily: { date: string; revenue: number; orders: number; refunds: number }[]; recent_orders: AdminOrder[]; order_statuses: { status: string; total: number }[] };
export type StoreSettings = { store_name: string; support_email: string; support_phone: string; drop_off_address: string; packing_instructions: string };
export type AdminPayout = { payout_id: string; amount: number; status: string; created_at: string; paid_at?: string; payment_reference?: string; beneficiary_ready?: boolean; bank_summary?: string; details_version: number; device_unit_id?: string; acquisition?: { valuation?: { inspection?: { trade_in_request?: { request_id: string; tracking_code: string; product_model?: { model_name: string }; user?: AdminUser } } } } };

export const labels: Record<string, string> = {
  ACTIVE: "Đang bán", HIDDEN: "Đã ẩn", RESERVED: "Đang giữ chỗ", SOLD: "Đã bán", AVAILABLE: "Sẵn sàng bán", IN_STOCK: "Chờ đăng bán", COMPANY: "ReLoop sở hữu", CUSTOMER: "Khách sở hữu",
  CONFIRMED: "Đã đặt COD", COD_COLLECTED: "Đã đối soát COD", PENDING_PAYMENT: "Chờ thanh toán", PAID: "Đã thanh toán", SHIPPED: "Đang giao hàng", DELIVERED: "Đã giao hàng", COMPLETED: "Hoàn tất", CANCELLED: "Đã hủy", EXPIRED: "Hết hạn", REFUND_PENDING: "Chờ hoàn tiền", REFUNDED: "Đã hoàn tiền", UNFULFILLED: "Chưa giao hàng", PENDING: "Chờ xử lý", PAID_OUT: "Đã chi trả", BLOCKED: "Đã khóa", VERIFIED: "Đã kiểm định", FROZEN: "Đã đóng băng", BUYER: "Khách hàng", ADMIN: "Quản trị viên", INSPECTOR: "Kiểm định viên",
};
export const dateTime = (value?: string) => value ? new Date(value).toLocaleString("vi-VN", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "—";
export const shortId = (value: string) => value.slice(0, 8).toUpperCase();

export function useAdminData<T>(path: string) {
  const [data, setData] = useState<T>();
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(true);
  const [revision, setRevision] = useState(0);
  const refresh = useCallback(() => setRevision(value => value + 1), []);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError(null);
    apiRequest<T>(path, { signal: controller.signal }).then(value => { if (!controller.signal.aborted) setData(value); })
      .catch(error => { if (!controller.signal.aborted) setError(error); }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [path, revision]);
  return { data, error, loading, refresh };
}

export function exportCsv(name: string, rows: (string | number)[][]) {
  const csv = "\uFEFF" + rows.map(row => row.map(cell => { const value = String(cell); return '"' + (/^[=+\-@\t\r]/.test(value) ? "'" : "") + value.replaceAll('"', '""') + '"'; }).join(",")).join("\r\n");
  const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
  const link = document.createElement("a"); link.href = url; link.download = name; link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
