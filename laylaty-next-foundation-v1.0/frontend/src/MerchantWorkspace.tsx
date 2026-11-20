import { useEffect, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, errorText, type Page, type Store } from './api';

type Branch = { id: number; name: string; city: string | null; active: boolean };
type Item = { id: number; type: 'product' | 'service'; name: string; description: string | null; price: string | null; active: boolean };
type Order = { id: number; customer_id: number; status: string; quoted_total: string | null; created_at: string };
type Booking = { id: number; customer_id: number; status: string; starts_at: string; ends_at: string };
type Staff = { id: number; user_id: number; branch_id: number | null; role: string; active: boolean };
type Tab = 'branches' | 'catalog' | 'staff' | 'orders' | 'bookings';
const tabs: { id: Tab; name: string }[] = [
  { id: 'branches', name: 'الفروع' }, { id: 'catalog', name: 'المنتجات والخدمات' },
  { id: 'staff', name: 'الموظفون' }, { id: 'orders', name: 'الطلبات' },
  { id: 'bookings', name: 'الحجوزات' },
];

export default function MerchantWorkspace() {
  const { id } = useParams();
  const base = `/api/v1/my/stores/${id}`;
  const [store, setStore] = useState<Store | null>(null);
  const [tab, setTab] = useState<Tab>('branches');
  const [branches, setBranches] = useState<Branch[]>([]);
  const [items, setItems] = useState<Item[]>([]);
  const [staff, setStaff] = useState<Staff[]>([]);
  const [orders, setOrders] = useState<Order[]>([]);
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [name, setName] = useState('');
  const [city, setCity] = useState('');
  const [itemType, setItemType] = useState<'product' | 'service'>('product');
  const [price, setPrice] = useState('');
  const [membership, setMembership] = useState('');
  const [role, setRole] = useState('employee');
  const [branchId, setBranchId] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  async function load() {
    const [s, b, i, o, k] = await Promise.all([
      api.get<Store>(base), api.get<Page<Branch>>(base + '/branches'),
      api.get<Page<Item>>(base + '/items'), api.get<Page<Order>>(base + '/orders'),
      api.get<Page<Booking>>(base + '/bookings'),
    ]);
    setStore(s.data); setBranches(b.data.data); setItems(i.data.data);
    setOrders(o.data.data); setBookings(k.data.data);
    // Staff records are owner-only. A manager may see their other permitted areas.
    try { const team = await api.get<Page<Staff>>(base + '/staff'); setStaff(team.data.data); }
    catch { setStaff([]); }
  }
  useEffect(() => {
    setStore(null); setError(''); void load().catch(e => setError(errorText(e)));
  }, [id]);

  async function submit(e: FormEvent, path: string, payload: object) {
    e.preventDefault(); setBusy(true); setError(''); setNotice('');
    try {
      await api.post(base + path, payload);
      await load(); setName(''); setCity(''); setPrice(''); setMembership('');
      setNotice('تم حفظ البيانات بنجاح.');
    } catch (err) { setError(errorText(err)); }
    finally { setBusy(false); }
  }
  async function advance(path: string, status: string) {
    setBusy(true); setError(''); setNotice('');
    try { await api.patch(base + path, { status }); await load(); setNotice('تم تحديث الحالة.'); }
    catch (err) { setError(errorText(err)); }
    finally { setBusy(false); }
  }

  return <main className="container content" dir="rtl">
    <Link className="text-button" to="/merchant">العودة إلى متاجري</Link>
    <h1>لوحة تشغيل {store?.name ?? 'المتجر'}</h1>
    <p className="muted">تشغيل تجريبي دون كاشير أو بوابة دفع. جميع الإجراءات تخضع لصلاحيات المتجر.</p>
    {error && <p role="alert" className="alert">{error}</p>}
    {notice && <p role="status" className="success-note">{notice}</p>}
    <div className="filters" role="tablist" aria-label="أقسام إدارة المتجر">
      {tabs.map(t => <button key={t.id} role="tab" aria-selected={tab === t.id}
        className={'filter ' + (tab === t.id ? 'active' : '')} onClick={() => setTab(t.id)}>{t.name}</button>)}
    </div>
    {tab === 'branches' && <section className="panel"><h2>الفروع</h2>
      {branches.map(b => <p key={b.id}>{b.name} — {b.city || 'المدينة غير محددة'} — {b.active ? 'نشط' : 'معطل'}</p>)}
      <form className="inline-form" onSubmit={e => void submit(e, '/branches', { name, city: city || null })}>
        <input required minLength={2} maxLength={120} aria-label="اسم الفرع" placeholder="اسم الفرع" value={name} onChange={e => setName(e.target.value)}/>
        <input maxLength={120} aria-label="المدينة" placeholder="المدينة" value={city} onChange={e => setCity(e.target.value)}/>
        <button className="btn" disabled={busy}>إضافة فرع</button>
      </form></section>}
    {tab === 'catalog' && <section className="panel"><h2>المنتجات والخدمات</h2>
      {items.map(i => <p key={i.id}>{i.name} — {i.type === 'product' ? 'منتج' : 'خدمة'} — {i.price ?? 'السعر بالاتفاق'} {i.active ? '' : '(معطل)'}</p>)}
      <form className="inline-form" onSubmit={e => void submit(e, '/items', { name, type: itemType, price: price === '' ? null : Number(price) })}>
        <input required minLength={2} maxLength={160} aria-label="اسم المنتج أو الخدمة" placeholder="الاسم" value={name} onChange={e => setName(e.target.value)}/>
        <select aria-label="النوع" value={itemType} onChange={e => setItemType(e.target.value as 'product' | 'service')}>
          <option value="product">منتج</option><option value="service">خدمة</option>
        </select>
        <input type="number" min="0" step="0.01" aria-label="السعر" placeholder="السعر اختياري" value={price} onChange={e => setPrice(e.target.value)}/>
        <button className="btn" disabled={busy || store?.activity?.kind === 'hall'}>إضافة</button>
      </form>{store?.activity?.kind === 'hall' && <p className="muted">القاعات تستخدم مسار الحجوزات المنفصل ولا تستخدم كاشير المتاجر.</p>}</section>}
    {tab === 'staff' && <section className="panel"><h2>الموظفون</h2>
      <small>إدارة الموظفين متاحة لمالك المتجر فقط. الإدخال برقم عضوية المستخدم.</small>
      {staff.map(s => <p key={s.id}>عضوية مستخدم #{s.user_id} — {s.role} — {s.active ? 'نشط' : 'معطل'}</p>)}
      <form className="inline-form" onSubmit={e => void submit(e, '/staff', { membership_number: membership, role, branch_id: branchId ? Number(branchId) : null })}>
        <input required aria-label="رقم العضوية" placeholder="LY-000000001" value={membership} onChange={e => setMembership(e.target.value)}/>
        <select aria-label="صلاحية الموظف" value={role} onChange={e => setRole(e.target.value)}><option value="employee">موظف</option><option value="manager">مدير</option></select>
        <select aria-label="فرع الموظف" value={branchId} onChange={e => setBranchId(e.target.value)}>
          <option value="">كل الفروع</option>{branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select><button className="btn" disabled={busy}>إضافة موظف</button>
      </form></section>}
    {tab === 'orders' && <section className="panel"><h2>الطلبات</h2><p className="muted">يتم الدفع للتاجر مباشرة خارج ليلتي.</p>
      {orders.length === 0 && <p>لا توجد طلبات.</p>}
      {orders.map(o => <div key={o.id} className="item-line"><span>طلب #{o.id} — {o.status} — {o.quoted_total ?? 'بانتظار التسعير'} ر.س</span>
        <div className="header-actions">{({ new: 'confirmed', confirmed: 'in_production', in_production: 'ready', ready: 'delivered' } as Record<string,string>)[o.status] &&
          <button disabled={busy} className="btn btn-sm" onClick={() => void advance(`/orders/${o.id}/status`,
            ({ new: 'confirmed', confirmed: 'in_production', in_production: 'ready', ready: 'delivered' } as Record<string,string>)[o.status])}>المرحلة التالية</button>}</div>
      </div>)}</section>}
    {tab === 'bookings' && <section className="panel"><h2>الحجوزات</h2>
      {bookings.length === 0 && <p>لا توجد طلبات حجز.</p>}
      {bookings.map(b => <div key={b.id} className="item-line"><span>حجز #{b.id} — {b.status} — {new Date(b.starts_at).toLocaleString('ar-SA')}</span>
        {b.status === 'requested' && <button className="btn btn-sm" disabled={busy}
          onClick={() => void advance(`/bookings/${b.id}/status`, 'confirmed')}>تأكيد الموعد</button>}
        {b.status === 'confirmed' && <button className="btn btn-sm" disabled={busy}
          onClick={() => void advance(`/bookings/${b.id}/status`, 'completed')}>اكتمال الحجز</button>}
      </div>)}</section>}
  </main>;
}
