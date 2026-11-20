import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, errorText, type Page } from './api';

type Order = { id: number; store_id: number; status: string; quoted_total: string | null; created_at: string };
type Booking = { id: number; store_id: number; status: string; starts_at: string; ends_at: string };

export default function MyRequests() {
  const [orders, setOrders] = useState<Order[]>([]);
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [error, setError] = useState('');
  useEffect(() => {
    void Promise.all([
      api.get<Page<Order>>('/api/v1/my/orders'),
      api.get<Page<Booking>>('/api/v1/my/bookings'),
    ]).then(([o, b]) => { setOrders(o.data.data); setBookings(b.data.data); })
      .catch(err => setError(errorText(err)));
  }, []);
  return <main className="container content" dir="rtl">
    <Link to="/dashboard" className="text-button">العودة للوحة العميل</Link>
    <h1>طلباتي وحجوزاتي</h1>
    <p className="muted">يمكنك متابعة حالة كل طلب. ليلتي وسيط ولا يستلم المدفوعات.</p>
    {error && <p className="alert" role="alert">{error}</p>}
    <div className="two-columns">
      <section className="panel"><h2>طلبات المنتجات والخدمات</h2>
        {orders.length === 0 && <p>لا توجد طلبات بعد.</p>}
        {orders.map(o => <div className="item-line" key={o.id}>
          <span>طلب #{o.id} — الحالة: {o.status}</span>
          <span>{o.quoted_total === null ? 'السعر بالاتفاق' : `${o.quoted_total} ر.س`}</span>
        </div>)}
      </section>
      <section className="panel"><h2>طلبات الحجوزات</h2>
        {bookings.length === 0 && <p>لا توجد حجوزات بعد.</p>}
        {bookings.map(b => <div className="item-line" key={b.id}>
          <span>حجز #{b.id} — {b.status}</span>
          <small>{new Date(b.starts_at).toLocaleString('ar-SA')}</small>
        </div>)}
      </section>
    </div>
    <small>تعرض الشاشة أول 20 سجلًا من كل نوع؛ التصفح بين الصفحات سيتم استكماله قبل الإطلاق.</small>
  </main>;
}
