import axios from 'axios';

export const api = axios.create({
  baseURL: '',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
  timeout: 15000,
});

export async function csrf(): Promise<void> {
  await api.get('/sanctum/csrf-cookie');
}

export function errorText(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const firstError = error.response?.data?.errors && Object.values(error.response.data.errors)[0];
    if (Array.isArray(firstError) && typeof firstError[0] === 'string') return firstError[0];
    if (error.response?.status === 419) return 'انتهت الجلسة. حدّث الصفحة ثم حاول مجددًا.';
    if (error.response?.status === 403 || error.response?.status === 404) return 'غير مصرح بهذا الإجراء أو لم يتم العثور على السجل.';
    if (!error.response) return 'تعذر الاتصال بالخادم. تحقق من تشغيل Laravel.';
  }
  return 'حدث خطأ غير متوقع. حاول مرة أخرى.';
}

export type User = { id: number; name: string; email: string; membership_number: string | null };
export type EventTask = { id: number; activity_id?: number | null; activity?: Activity | null; task_template_id?: number | null; title: string; status: 'pending' | 'in_progress' | 'completed'; priority: 'normal' | 'high'; sort_order: number; due_date: string | null };
export type Event = { id: number; owner_id: number; title: string; event_type: string; event_date: string | null; city: string | null; budget: string | null; tasks_count?: number; tasks?: EventTask[] };
export type Activity = { id: number; name_ar: string; slug: string; kind: string };
export type Store = { id: number; owner_id: number; name: string; slug: string; status: string; description: string | null; activity: Activity };
export type Invitation = { id: number; event_id: number; event: { id: number; title: string; event_type: string } };
export type Page<T> = { data: T[]; current_page: number; last_page: number };

export type StoreDocument = { id: number; store_id: number; document_type: 'commercial_registration' | 'freelance_certificate'; original_name: string; review_status: string; created_at: string };

export type CatalogItem = {
  id: number;
  store_id: number;
  name: string;
  description: string | null;
  item_type: 'product' | 'service' | 'rental' | 'package';
  indicative_price: string | null;
  active: boolean;
};
export type ServiceRequestStatus = 'new' | 'confirmed' | 'in_progress' | 'completed' | 'declined' | 'cancelled';
export type ServiceRequest = {
  id: number;
  customer_id: number;
  event_id: number;
  store_id: number;
  catalog_item_id: number;
  event_task_id: number | null;
  requested_date: string | null;
  indicative_price: string | null;
  status: ServiceRequestStatus;
  created_at: string;
  store?: Pick<Store, 'id' | 'name' | 'slug'>;
  catalog_item?: Pick<CatalogItem, 'id' | 'name'>;
  event?: Pick<Event, 'id' | 'title' | 'event_date'>;
};
export type PublicStore = { store: Store; catalog: Page<CatalogItem> };

export function moneySAR(value: string | number | null | undefined): string {
  if (value == null || value === '') return 'السعر حسب الاتفاق';
  return `${Number(value).toLocaleString('ar-SA', { maximumFractionDigits: 2, minimumFractionDigits: 2 })} ر.س`;
}

export type StoreBranch = { id: number; store_id: number; name: string; city: string | null; active: boolean };
export type BookingResource = { id: number; store_id: number; branch_id: number; name: string; kind: 'staff_slot' | 'room' | 'equipment' | 'service_slot'; active: boolean };
export type AppointmentBooking = {
  id: number; store_id: number; branch_id: number; booking_resource_id: number;
  service_request_id: number; customer_id: number; start_at: string; end_at: string;
  status: 'confirmed' | 'completed' | 'cancelled';
  resource?: Pick<BookingResource, 'id' | 'name'>;
  branch?: Pick<StoreBranch, 'id' | 'name'>;
};
export type StoreStaff = { id: number; user_id: number; branch_id: number | null; employee_number: string | null; role: string; active: boolean; user?: { id: number; name: string; membership_number: string | null } };
export type StaffInvitation = { id: number; store_id: number; branch_id: number; employee_number: string; role: string; status: 'pending' | 'accepted' | 'declined'; store?: Pick<Store, 'id' | 'name'>; branch?: Pick<StoreBranch, 'id' | 'name'> };

export function riyadhDate(value: string): string {
  return new Date(value).toLocaleDateString('ar-SA-u-ca-gregory', {timeZone:'Asia/Riyadh', day:'numeric', month:'long', year:'numeric'});
}
export function riyadhTime(value: string): string {
  return new Date(value).toLocaleTimeString('ar-SA', {timeZone:'Asia/Riyadh', hour:'2-digit', minute:'2-digit'});
}
