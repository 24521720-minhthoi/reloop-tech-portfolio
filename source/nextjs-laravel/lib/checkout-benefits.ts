"use client";

import { useCallback, useEffect, useState } from "react";
import { apiRequest } from "./api-client";

export type CheckoutVoucher = { id: string; code: string; amount: number; status: string; expires_at: string; eligible: boolean; reason: string | null; discount: number };
export type CheckoutBenefits = {
  subtotal: number; shipping_fee: number; shipping_discount: number; wallet_balance: number; wallet_applied: number; total_amount: number;
  minimum_order: number; selected_code: string; selected_error: string | null; recommended_code: string | null; vouchers: CheckoutVoucher[];
};

export function useCheckoutBenefits(ids: string[], shippingMethod: string, code = "", useWallet = false, carrier?: { shipping_quote_id?: string; shipping_address: import('./shop-api').ShippingAddress }) {
  const body = JSON.stringify({ listing_ids: ids, shipping_method: shippingMethod, reward_code: code, use_wallet: useWallet, ...(shippingMethod === 'CARRIER' ? carrier : {}) });
  const enabled = ids.length > 0 && (shippingMethod !== 'CARRIER' || !!carrier?.shipping_quote_id);
  const [result, setResult] = useState<{ key: string; data?: CheckoutBenefits; error?: unknown }>();
  const [revision, setRevision] = useState(0);
  const requestKey = body + "#" + revision;
  const refresh = useCallback(() => setRevision(value => value + 1), []);
  useEffect(() => { window.addEventListener("focus", refresh); return () => window.removeEventListener("focus", refresh); }, [refresh]);
  useEffect(() => {
    if (!enabled) return;
    const controller = new AbortController();
    const timer = setTimeout(() => apiRequest<CheckoutBenefits>("/buyer/checkout/benefits", { method: "POST", body, signal: controller.signal })
      .then(data => { if (!controller.signal.aborted) setResult({ key: requestKey, data }); })
      .catch(error => { if (!controller.signal.aborted) setResult({ key: requestKey, error }); }), 120);
    return () => { clearTimeout(timer); controller.abort(); };
  }, [body, requestKey, enabled]);
  const validateCode = useCallback((candidate: string) => apiRequest<CheckoutBenefits>("/buyer/checkout/benefits", {
    method: "POST", body: JSON.stringify({ ...JSON.parse(body), reward_code: candidate }),
  }), [body]);
  return { data: result?.key === requestKey ? result.data : undefined, error: result?.key === requestKey ? result.error : undefined,
    loading: enabled && (result?.key !== requestKey || (!result?.data && !result?.error)), refresh, validateCode };
}
