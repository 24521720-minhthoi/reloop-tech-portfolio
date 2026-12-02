/**
 * ReLoop Tech - Trade-in API Client
 * Gọi Laravel qua API proxy cùng nguồn của Next.js.
 * Routes tham chiếu:
 * - POST /api/v1/trade-in/estimate (TradeInRequestController@estimate)
 * - POST /api/v1/trade-in/submit   (TradeInRequestController@submit)
 */

import { getAccessToken } from "./api-client";

const API_BASE_URL = (process.env.NEXT_PUBLIC_API_URL || "/api").replace(/\/$/, "");

export interface EstimatePayload {
  model_id: number;
  cosmetic_condition: "LIKE_NEW_99" | "MINOR_SCRATCH_98" | "HEAVY_SCRATCH_95" | "DENTED_88";
  screen_status: "ORIGINAL_INTACT" | "SCRATCHED" | "REPLACED";
  battery_status: "HEALTH_ABOVE_85" | "HEALTH_BELOW_85" | "REPLACED";
  accessories: "FULL_BOX" | "CABLE_ONLY" | "NO_ACCESSORY";
}

export interface SubmitTradeInPayload extends EstimatePayload {
  delivery_method: "DOOR_TO_DOOR_PICKUP" | "DROP_OFF";
  pickup_address?: string;
  pickup_contact_name: string;
  pickup_contact_phone: string;
}

export async function fetchTradeInEstimate(payload: EstimatePayload) {
  const token = getAccessToken();
  const response = await fetch(`${API_BASE_URL}/v1/trade-in/estimate`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: JSON.stringify(payload),
  });

  if (!response.ok) {
    const errorData = await response.json().catch(() => ({})) as { message?: string };
    throw new Error(errorData.message || "Không thể tính định giá sơ bộ.");
  }

  return response.json();
}

export async function submitTradeInRequest(payload: SubmitTradeInPayload, token = getAccessToken()) {
  const headers: Record<string, string> = {
    "Content-Type": "application/json",
    Accept: "application/json",
  };

  if (token) {
    headers["Authorization"] = `Bearer ${token}`;
  }

  const response = await fetch(`${API_BASE_URL}/v1/trade-in/submit`, {
    method: "POST",
    headers,
    body: JSON.stringify(payload),
  });

  if (!response.ok) {
    const errorData = await response.json().catch(() => ({})) as { message?: string };
    throw new Error(errorData.message || "Gửi yêu cầu thu mua thất bại.");
  }

  return response.json();
}
