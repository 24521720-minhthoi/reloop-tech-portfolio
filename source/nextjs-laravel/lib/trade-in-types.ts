export const tradeStatuses: Record<string,string> = { WAREHOUSE_ARRIVED:"GHN đã giao kiện · chờ kho xác nhận", PAID_OUT:"Đã chi trả thu mua", SUBMITTED:"Đã gửi yêu cầu", RECEIVED:"Đã nhận máy", INSPECTING:"Đang kiểm định", VALUED:"Đã có báo giá", VALUATED:"Đã có báo giá", ACCEPTED:"Đã đồng ý bán", REJECTED:"Đã yêu cầu nhận lại máy", EXPIRED:"Báo giá đã hết hạn", PICKUP_SCHEDULED:"Chờ xác nhận lấy máy", IN_TRANSIT:"Đang chuyển đến ReLoop", WAREHOUSE_RECEIVED:"ReLoop đã nhận máy", IN_INSPECTION:"Đang kiểm định", FINAL_QUOTE_PENDING:"Chờ bạn phản hồi báo giá", RETURN_PENDING:"Chờ gửi trả máy", RETURN_IN_TRANSIT:"Đang gửi trả máy", RETURNED:"Đã nhận lại máy" };
export type TradeInOffer = { valuation_id: string; revision_number: number; previous_valuation_id?: string | null; final_price: number | string; status: string; expired_at: string; created_at: string; issuer_name?: string; revision_reason?: string };
export type TradeInQuoteRoom = { request_id: string; current: TradeInOffer | null; history: TradeInOffer[]; can_revise: boolean; is_admin: boolean; revision_hint: string };
export type TradeIn = {
  request_id:string;status:string;logistics_status:string;created_at:string;preliminary_price:number|string;
  product_model?:{model_name:string};delivery_method:string;tracking_code:string;pickup_address:string|null;pickup_contact_name:string|null;pickup_contact_phone:string|null;
  carrier_shipments?:{id:string;direction:string;status:string}[];
  carrier_logistics_required?:boolean;
  final_offer?:TradeInOffer|null;
  quote_history?:TradeInOffer[];
  reverse_shipment?:{tracking_code:string;return_address:string;recipient_name:string;recipient_phone:string;status:string;rejection_reason:string;shipped_at:string|null;delivered_at:string|null}|null;
  inspections?:{inspection_id:string;valuations?:TradeInOffer[];test_results:{test_result_id?:string;component_name:string;pass_status:boolean;note:string}[]}[];
  tracking_timeline:{status:string;title:string;description:string;location:string;event_time:string}[];
};
