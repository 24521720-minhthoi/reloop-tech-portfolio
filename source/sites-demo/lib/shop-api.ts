import { apiRequest } from "./api-client";

export interface Passport {
  passport_code: string;
  verified_at: string | null;
  checklist: { component_name: string; status: string; note: string }[];
  grade_badge: { criteria?: string; badge_text: string };
}

export interface Listing {
  is_demo?: boolean;
  source_condition?: string | null;
  source_specs?: Record<string, string>;
  model_id?: number;
  specs?: { ram_gb?: number; storage_gb?: number; color?: string };
  accessories?: string | null;
  listing_id: string;
  title: string;
  price: number | string;
  status: string;
  grade_code: string;
  grade_label_vn: string;
  image_url?: string;
  gallery_urls?: string[];
  description?: string;
  device_passport_tab: Passport;
  device_unit?: { product_model?: { model_name: string; brand?: { name: string }; category?: { name: string } } };
}

export interface CartItem {
  item_id: string;
  listing_id: string;
  listing: Listing;
}

export interface Cart { items: CartItem[] }

export interface Order {
  wallet_applied?: number;
  shipping_discount?: number;
  shipping_address?: ShippingAddress | null;
  contact_email?: string;
  shipping_method?: string;
  shipping_fee?: string | number;
  subtotal?: string | number;
  customer_note?: string;
  payment_method?: string;
  payment_expires_at?: string | null;
  email_status?: string;
  confirmation_sent_at?: string;
  receipt_sent_at?: string;
  cancellation_mode?: string | null;
  cancellation?: import("./order-cancellations").OrderCancellation | null;
  order_id: string;
  total_amount: string | number;
  status: string;
  created_at: string;
  return_policy?: {can_return:boolean;can_report_missing:boolean;request_until?:string;request_days:number;ship_days:number;cases?:{return_id:string;listing_id:string;status:string}[]};
  fulfillment?: { status: string; carrier?: string; tracking_code?: string } | null;
  items: { order_item_id?: string; listing_id: string; product_name: string; unit_price: string | number; price_at_purchase: string | number }[];
}

export const money = (value: number | string) => `${Number(value).toLocaleString("vi-VN")}₫`;
export const getListings = () => apiRequest<Listing[]>("/catalog/listings");
export const getListing = (id: string) => apiRequest<Listing>(`/catalog/listings/${encodeURIComponent(id)}`);
export const getCart = () => apiRequest<Cart>("/buyer/cart");
export const cartChanged = () => window.dispatchEvent(new Event("reloop:cart"));

export async function addToCart(listingId: string) {
  await apiRequest("/buyer/cart/add", { method: "POST", body: JSON.stringify({ listing_id: listingId }) });
  cartChanged();
}

export async function removeFromCart(listingId: string) {
  await apiRequest("/buyer/cart/remove", { method: "POST", body: JSON.stringify({ listing_id: listingId }) });
  cartChanged();
}

export interface ShippingAddress { name: string; phone: string; province: string; ward: string; address: string; province_id?: number; ward_id?: number }
export interface CheckoutInput { shipping_address: ShippingAddress; shipping_quote_id?: string; contact_email: string; shipping_method: string; payment_method: string; customer_note: string; checkout_key: string; reward_code?: string; use_wallet?: boolean; expected_total?: number; expected_wallet_applied?: number }
export interface CarrierConnection { mode: string; label: string; enabled: boolean; ready: boolean; demo: boolean; message: string }
export interface ShippingQuote { id: string; mode: string; label: string; fee: number; expires_at: string; parcel: { weight_g: number; length_cm: number; width_cm: number; height_cm: number }; pricing: { estimate: string; expected_delivery_time?: string; insurance_value?: number } }
export interface CheckoutOptions { shipping: { code: string; name: string; fee: number; estimate: string }[]; carrier?: CarrierConnection; payment_methods: { code: string; name: string; description: string }[]; mail_preview_url?: string | null }
export interface PaymentDetails { transaction_id: string; transaction_code: string; amount: number; qr_code: string; expires_at: string; is_sandbox: boolean; automatic_confirmation?: boolean; transfer_reference: string; bank?: { name: string; bin: string; account: string; account_name: string } | null }
export const getCheckoutOptions = () => apiRequest<CheckoutOptions>("/checkout/options");
export const getOrder = (id: string) => apiRequest<Order>(`/buyer/orders/${encodeURIComponent(id)}`);
export const payOrder = (id: string) => apiRequest<PaymentDetails>(`/buyer/orders/${encodeURIComponent(id)}/pay`, { method: "POST", body: "{}" });
export async function createOrder(listingIds: string[], input: CheckoutInput) {
  const order = await apiRequest<Order>("/buyer/checkout", {
    method: "POST", body: JSON.stringify({ listing_ids: listingIds, ...input }),
  });
  cartChanged();
  return order;
}
