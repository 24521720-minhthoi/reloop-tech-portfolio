import { API_BASE_URL, apiRequest, getAccessToken } from "./api-client";

export const returnStatuses: Record<string,string> = { REQUESTED:"Đang xét duyệt", APPROVED:"Được chấp nhận gửi trả", AWAITING_SHIPMENT:"Chờ bàn giao hàng", IN_TRANSIT:"Đang vận chuyển về ReLoop", WAREHOUSE_ARRIVED:"Kiện đã đến kho, chờ xác nhận", INSPECTION_REVIEW:"Cần đối soát kết quả kiểm tra", RECEIVED:"Đã nhận hàng, đang kiểm tra", REFUND_PENDING:"Đang xử lý hoàn tiền", REFUNDED:"Đã hoàn tiền", REJECTED:"Yêu cầu không được chấp nhận", CANCELLED:"Đã hủy yêu cầu" };
export const returnReasons: Record<string,string> = { DAMAGED:"Thiết bị bị hư hỏng", NOT_AS_DESCRIBED:"Khác với mô tả / hồ sơ kiểm định", WRONG_ITEM:"Nhận sai thiết bị", MISSING_ITEM:"Thiếu sản phẩm hoặc phụ kiện", NOT_RECEIVED:"Chưa nhận được hàng", OTHER:"Lý do khác" };
export type ReturnCase = {
  return_id:string; order_id:string; listing_id:string; product_name:string; reason:string; description:string;
  requested_resolution:string; approved_resolution:string|null; status:string; refund_amount:string|number; wallet_refund_amount?: number;
  review_note:string|null; pickup_method:string|null; pickup_address:string|null; contact_name:string|null; contact_phone:string|null;
  tracking_code:string|null; refund_reference:string|null; created_at:string;
  ship_by?:string; review_due_at?:string; received_at?:string; evidence_request?:string; external_carrier?:string; external_tracking?:string; can_cancel?:boolean; carrier_logistics_required?:boolean; shipping_refund_amount?:number;
  inspection?:{serial_reference:string;accessories:string;condition:string;note:string;result:string}; inspection_identifiers?:string[];
  evidence:{index:number;name:string;mime:string}[];
  timeline:{event_id:string;status:string;note:string;created_at:string}[];
};
export const getReturn = (id:string, signal?:AbortSignal) => apiRequest<ReturnCase>(`/returns/${encodeURIComponent(id)}`,{signal});

export async function downloadEvidence(id:string,index:number,name:string) {
  const response=await fetch(`${API_BASE_URL}/returns/${encodeURIComponent(id)}/evidence/${index}`,{headers:{Authorization:`Bearer ${getAccessToken()}`},signal:AbortSignal.timeout(45000)});
  if(!response.ok) throw new Error("Không thể tải bằng chứng. Vui lòng kiểm tra lại quyền truy cập.");
  const url=URL.createObjectURL(await response.blob());
  const link=document.createElement("a"); link.href=url; link.download=name; link.click();
  setTimeout(()=>URL.revokeObjectURL(url),1000);
}
