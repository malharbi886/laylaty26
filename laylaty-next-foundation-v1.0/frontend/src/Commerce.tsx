import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link, useParams } from 'react-router-dom';
import {
  ArrowLeft, CalendarCheck, CalendarDays, CheckCircle2, ChevronLeft, Clock3,
  FileText, ListChecks, Package, Plus, ShieldCheck, ShoppingBag, Store as StoreIcon,
  XCircle,
} from 'lucide-react';
import {
  api, errorText, moneySAR, type CatalogItem, type Event, type Page,
  type PublicStore, type ServiceRequest, type ServiceRequestStatus, type Store,
} from './api';

const statusLabel: Record<ServiceRequestStatus, string> = {
  new: 'بانتظار مراجعة المتجر',
  confirmed: 'تم قبول الطلب',
  in_progress: 'قيد التنفيذ',
  completed: 'مكتمل',
  declined: 'اعتذر المتجر',
  cancelled: 'ملغي',
};
const kindLabel: Record<CatalogItem['item_type'], string> = {
  product: 'منتج', service: 'خدمة', rental: 'تأجير', package: 'باقة',
};
const nextActions: Partial<Record<ServiceRequestStatus, { status: ServiceRequestStatus; label: string }[]>> = {
  new: [{ status: 'confirmed', label: 'قبول الطلب' }, { status: 'declined', label: 'الاعتذار عن الطلب' }],
  confirmed: [{ status: 'in_progress', label: 'بدء التنفيذ' }],
  in_progress: [{ status: 'completed', label: 'تأكيد الإنجاز' }],
};
const requestDate = (date?: string | null) => date
  ? new Date(`${date.slice(0, 10)}T12:00:00`).toLocaleDateString('ar-SA', { year: 'numeric', month: 'long', day: 'numeric' })
  : 'لم يُحدد الموعد';

function Notice({ error, success }: { error?: string; success?: string }) {
  return <div aria-live="polite">{error && <p className="alert" role="alert">{error}</p>}{success && <p className="success-note">{success}</p>}</div>;
}
function RequestStatus({ status }: { status: ServiceRequestStatus }) {
  return <span className={`request-status request-status-${status}`}>{statusLabel[status]}</span>;
}
function Empty({ icon, title, description, action }: { icon: ReactNode; title: string; description: string; action?: ReactNode }) {
  return <div className="empty-state commerce-empty">{icon}<h3>{title}</h3><p>{description}</p>{action}</div>;
}

export function Storefront({ userId }: { userId: number | null }) {
  const signedIn = userId !== null;
  const { slug } = useParams();
  const [data, setData] = useState<PublicStore | null>(null);
  const [events, setEvents] = useState<Event[]>([]);
  const [catalogPage, setCatalogPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [selected, setSelected] = useState<CatalogItem | null>(null);
  const [eventId, setEventId] = useState('');
  const [taskId, setTaskId] = useState('');
  const [selectedEventTasks, setSelectedEventTasks] = useState<Event['tasks']>([]);
  const [desiredDate, setDesiredDate] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const pendingKey = useRef<string | null>(null);
  useEffect(() => {
    let active = true;
    setLoading(true); setError(''); setData(null);
    void api.get<PublicStore>(`/api/v1/stores/${encodeURIComponent(slug ?? '')}?page=${catalogPage}`)
      .then(r => { if (active) setData(r.data); })
      .catch(e => { if (active) setError(errorText(e)); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [slug, catalogPage]);
  useEffect(() => {
    if (!signedIn) return;
    void api.get<Page<Event>>('/api/v1/events').then(r => setEvents(r.data.data)).catch(() => {});
  }, [signedIn]);
  useEffect(() => {
    if (!eventId) { setSelectedEventTasks([]); return; }
    let active = true;
    void api.get<Event>(`/api/v1/events/${eventId}`).then(r => {
      if (active) setSelectedEventTasks(r.data.tasks ?? []);
    }).catch(() => { if (active) setSelectedEventTasks([]); });
    return () => { active = false; };
  }, [eventId]);
  const ownEvents = useMemo(() => events.filter(ev => ev.owner_id === userId), [events, userId]);
  const linkedTasks = selectedEventTasks?.filter(t =>
    !t.activity_id || t.activity_id === data?.store.activity?.id,
  ) ?? [];
  const halls = data?.store.activity?.kind === 'hall';
  useEffect(() => {
    if (selected) window.requestAnimationFrame(() => document.getElementById('service-request')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
  }, [selected]);
  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!selected || !eventId) return;
    setBusy(true); setError(''); setSuccess('');
    try {
      pendingKey.current ??= crypto.randomUUID();
      await api.post('/api/v1/requests', {
        client_request_id: pendingKey.current,
        event_id: Number(eventId), catalog_item_id: selected.id,
        event_task_id: taskId ? Number(taskId) : null,
        requested_date: desiredDate || null, notes: notes || null,
      });
      pendingKey.current = null;
      setSuccess('تم إرسال الطلب بنجاح. يمكنك متابعة الرد من صفحة طلباتي. لم يتم تأكيد أي حجز أو تحصيل مبلغ.');
      setSelected(null); setNotes(''); setDesiredDate(''); setTaskId('');
    } catch (err) { setError(errorText(err)); }
    finally { setBusy(false); }
  }
  return <main className="container content commerce-page">
    <div className="breadcrumbs"><Link to="/stores">المتاجر</Link><ChevronLeft size={16}/><span>{data?.store.name ?? 'تفاصيل المتجر'}</span></div>
    {loading && <div className="commerce-skeleton" aria-label="جارٍ تحميل المتجر"/>}
    <Notice error={error} success={success}/>
    {data && <>
      <section className="store-hero-panel"><div className="store-emblem"><StoreIcon size={31}/></div>
        <div><p className="eyebrow">متجر معتمد عبر ليلتي</p><h1>{data.store.name}</h1><p>{data.store.description || 'خدمات وتجهيزات للمناسبات من متجر معتمد على المنصة.'}</p><span className="soft-pill"><ShieldCheck size={15}/>{data.store.activity?.name_ar}</span></div>
      </section>
      <div className="commerce-section-head"><div><p className="eyebrow dark">دليل الخدمات</p><h2>اكتشف ما يقدمه المتجر</h2><p className="muted">الأسعار الظاهرة استرشادية ولا تعني وجود حجز مؤكد.</p></div></div>
      {halls && <p className="commerce-info">حجز القاعات متاح من خلال نظام حجز القاعات في ليلتي، وليس عبر طلبات الخدمات هنا.</p>}
      <div className="catalog-grid">
        {data.catalog.data.map(item => <article className="catalog-card" key={item.id}>
          <div className="catalog-art"><ShoppingBag size={31}/><span>{kindLabel[item.item_type]}</span></div>
          <div className="catalog-body"><h3>{item.name}</h3><p>{item.description || 'تفاصيل الخدمة يحددها المتجر عند التواصل.'}</p>
            <div className="catalog-bottom"><strong>{moneySAR(item.indicative_price)}</strong>
              {!halls && (signedIn ? <button className="btn btn-sm" onClick={() => { setSelected(item); pendingKey.current = null; setError(''); setSuccess(''); }}>
                اطلب الخدمة <ArrowLeft size={15}/>
              </button> : <Link className="btn btn-sm" to="/login">سجّل للدخول</Link>)}
            </div>
          </div>
        </article>)}
      </div>
      {data.catalog.last_page > 1 && <nav className="market-pagination" aria-label="صفحات خدمات المتجر"><button className="btn btn-quiet btn-sm" disabled={catalogPage <= 1} onClick={() => setCatalogPage(p => p - 1)}>السابق</button><span>صفحة {catalogPage} من {data.catalog.last_page}</span><button className="btn btn-quiet btn-sm" disabled={catalogPage >= data.catalog.last_page} onClick={() => setCatalogPage(p => p + 1)}>التالي</button></nav>}
      {!data.catalog.data.length && <Empty icon={<Package/>} title="لا توجد خدمات منشورة" description="سيضيف المتجر منتجاته وخدماته بعد التجهيز."/>}
      {selected && <section className="request-composer panel" id="service-request" aria-labelledby="new-request-heading">
        <div className="panel-header"><h2 id="new-request-heading">طلب خدمة: {selected.name}</h2><button className="text-button" onClick={() => setSelected(null)}><XCircle size={18}/> إغلاق</button></div>
        <p className="muted">الطلب استفسار رسمي يُرسل للمتجر، ولا يثبت توفر الموعد أو السداد.</p>
        <form onSubmit={submit} className="stack">
          <div className="form-row"><label>المناسبة<select required value={eventId} onChange={e => { setEventId(e.target.value); setTaskId(''); pendingKey.current = null; }}><option value="">اختر مناسبتك</option>{ownEvents.map(e => <option key={e.id} value={e.id}>{e.title}</option>)}</select></label>
            <label>التاريخ المطلوب (اختياري)<input type="date" value={desiredDate} onChange={e => { setDesiredDate(e.target.value); pendingKey.current = null; }}/></label></div>
          <label>ربط الطلب بمهمة (اختياري)<select value={taskId} onChange={e => { setTaskId(e.target.value); pendingKey.current = null; }}><option value="">بدون ربط</option>{linkedTasks.map(t => <option key={t.id} value={t.id}>{t.title}</option>)}</select></label>
          <label>تفاصيل احتياجك<textarea rows={3} value={notes} maxLength={1000} onChange={e => { setNotes(e.target.value); pendingKey.current = null; }} placeholder="مثال: تفاصيل المكان، الكمية أو موعد التسليم المطلوب"/></label>
          {!ownEvents.length && <p className="commerce-info">يجب إنشاء مناسبة أولًا قبل إرسال طلب خدمة. <Link to="/events/new">إنشاء مناسبة</Link></p>}
          <button className="btn" type="submit" disabled={busy || !eventId}>{busy ? 'جارٍ إرسال الطلب...' : 'إرسال الطلب للمتجر'}</button>
        </form>
      </section>}
    </>}
  </main>;
}

export function CustomerRequests() {
  const [requests, setRequests] = useState<ServiceRequest[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [busyId, setBusyId] = useState<number | null>(null);
  async function load() {
    const r = await api.get<Page<ServiceRequest>>('/api/v1/requests');
    setRequests(r.data.data);
  }
  useEffect(() => { void load().catch(err => setError(errorText(err))).finally(() => setLoading(false)); }, []);
  async function cancel(id: number) {
    setBusyId(id); setError(''); setMessage('');
    try { await api.patch(`/api/v1/requests/${id}/cancel`); setMessage('أُلغي الطلب بنجاح.'); await load(); }
    catch (err) { setError(errorText(err)); } finally { setBusyId(null); }
  }
  return <main className="container content commerce-page">
    <div className="section-head"><div><p className="eyebrow dark">رحلة المناسبة</p><h1>طلبات خدماتي</h1><p className="muted">تابع ردود المتاجر ومراحل تنفيذ الطلبات في مكان واحد.</p></div><Link className="btn btn-quiet" to="/stores">استكشف المتاجر <ArrowLeft size={16}/></Link></div>
    <Notice error={error} success={message}/>
    {loading && <div className="commerce-skeleton" aria-label="جارٍ تحميل الطلبات"/>}
    {!loading && !requests.length && <Empty icon={<ListChecks/>} title="لم تُرسل أي طلب بعد" description="اختر متجرًا وخدمة، ثم اربط الطلب بمناسبتك." action={<Link className="btn" to="/stores">تصفح المتاجر</Link>}/>}
    <div className="request-list">{requests.map(req => <article key={req.id} className="request-card">
      <div className="request-header"><div><span className="request-number">طلب #{req.id}</span><h3>{req.catalog_item?.name ?? 'خدمة'}</h3><p>{req.store?.name} · {req.event?.title}</p></div><RequestStatus status={req.status}/></div>
      <div className="request-meta"><span><CalendarDays size={16}/> {requestDate(req.requested_date)}</span><span><FileText size={16}/> {moneySAR(req.indicative_price)}</span></div>
      <div className="request-footer"><small>المبلغ استرشادي وليس إيصال دفع.</small>{['new', 'confirmed'].includes(req.status) && <button className="text-button danger" disabled={busyId === req.id} onClick={() => void cancel(req.id)}>إلغاء الطلب</button>}</div>
    </article>)}</div>
  </main>;
}

export function MerchantWorkbench() {
  const { id } = useParams();
  const [store, setStore] = useState<Store | null>(null);
  const [items, setItems] = useState<CatalogItem[]>([]);
  const [requests, setRequests] = useState<ServiceRequest[]>([]);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [price, setPrice] = useState('');
  const [kind, setKind] = useState<CatalogItem['item_type']>('service');
  const [busy, setBusy] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [tab, setTab] = useState<'requests' | 'catalog'>('requests');
  async function load() {
    const [a, b, c] = await Promise.all([
      api.get<Store>(`/api/v1/my/stores/${id}`),
      api.get<Page<CatalogItem>>(`/api/v1/my/stores/${id}/catalog`),
      api.get<Page<ServiceRequest>>(`/api/v1/my/stores/${id}/requests`),
    ]);
    setStore(a.data); setItems(b.data.data); setRequests(c.data.data);
  }
  useEffect(() => { void load().catch(err => setError(errorText(err))); }, [id]);
  async function addItem(e: FormEvent) {
    e.preventDefault(); setBusy(true); setError(''); setMessage('');
    try {
      await api.post(`/api/v1/my/stores/${id}/catalog`, {
        name, description: description || null, item_type: kind,
        indicative_price: price === '' ? null : Number(price),
      });
      setName(''); setDescription(''); setPrice('');
      setMessage('تمت إضافة العنصر إلى كتالوج المتجر.'); await load();
    } catch (err) { setError(errorText(err)); } finally { setBusy(false); }
  }
  async function toggleItem(item: CatalogItem) {
    setBusyId(item.id); setError(''); setMessage('');
    try { await api.patch(`/api/v1/my/stores/${id}/catalog/${item.id}`, { active: !item.active }); await load(); }
    catch (err) { setError(errorText(err)); } finally { setBusyId(null); }
  }
  async function changeStatus(req: ServiceRequest, status: ServiceRequestStatus) {
    setBusyId(req.id); setError(''); setMessage('');
    try { await api.patch(`/api/v1/my/stores/${id}/requests/${req.id}/status`, { status }); setMessage('تم تحديث الطلب وإشعار النظام بحالته الجديدة.'); await load(); }
    catch (err) { setError(errorText(err)); } finally { setBusyId(null); }
  }
  return <main className="container content commerce-page">
    <div className="breadcrumbs"><Link to="/merchant">متاجري</Link><ChevronLeft size={16}/>{store?.name ?? 'إدارة المتجر'}</div>
    <section className="merchant-topline"><div><p className="eyebrow dark">مساحة العمل</p><h1>{store?.name ?? 'إدارة متجرك'}</h1><p className="muted">الطلبات والكتالوج في واجهة واحدة، مع فصل بيانات كل متجر.</p></div><span className="soft-pill">{store?.status === 'approved' ? <><CheckCircle2 size={16}/> معتمد</> : <><Clock3 size={16}/> بانتظار الاعتماد</>}</span></section>
    <div className="booking-workbench-action"><Link className="btn" to={`/merchant/stores/${id}/schedule`}><CalendarDays size={17}/> التقويم والفروع والموظفون <ArrowLeft size={16}/></Link></div>
    <div className="commerce-stats"><div><span>الطلبات الجديدة</span><strong>{requests.filter(x => x.status === 'new').length}</strong></div><div><span>قيد التنفيذ</span><strong>{requests.filter(x => x.status === 'in_progress').length}</strong></div><div><span>المنتجات والخدمات</span><strong>{items.filter(x => x.active).length}</strong></div></div>
    <Notice error={error} success={message}/>
    <div className="commerce-tabs" role="tablist" aria-label="إدارة المتجر"><button role="tab" aria-selected={tab === 'requests'} className={tab === 'requests' ? 'active' : ''} onClick={() => setTab('requests')}><CalendarCheck size={17}/> طلبات العملاء</button><button role="tab" aria-selected={tab === 'catalog'} className={tab === 'catalog' ? 'active' : ''} onClick={() => setTab('catalog')}><ShoppingBag size={17}/> المنتجات والخدمات</button></div>
    {tab === 'requests' && <section aria-label="طلبات المتجر">
      {!requests.length && <Empty icon={<CalendarCheck/>} title="لا توجد طلبات بعد" description="عندما يختار عميل خدمة معتمدة ستظهر هنا للمراجعة."/>}
      <div className="request-list">{requests.map(req => <article className="request-card" key={req.id}>
        <div className="request-header"><div><span className="request-number">طلب #{req.id}</span><h3>{req.catalog_item?.name ?? 'خدمة'}</h3><p>المناسبة: {req.event?.title ?? '—'}</p></div><RequestStatus status={req.status}/></div>
        <div className="request-meta"><span><CalendarDays size={16}/> {requestDate(req.requested_date)}</span><span><FileText size={16}/> {moneySAR(req.indicative_price)}</span></div>
        <div className="request-footer"><small>تأكيد الطلب لا يعني تحصيل الدفعة.</small><div className="request-actions">{nextActions[req.status]?.map(action => <button key={action.status} className={action.status === 'declined' ? 'btn btn-quiet btn-sm' : 'btn btn-sm'} disabled={busyId === req.id} onClick={() => void changeStatus(req, action.status)}>{action.label}</button>)}</div></div>
      </article>)}</div>
    </section>}
    {tab === 'catalog' && <div className="two-columns"><section className="panel"><h2>كتالوج المتجر</h2>{!items.length && <p className="muted">أضف أول خدمة ليبدأ المتجر بالاستعداد للنشر.</p>}{items.map(item => <div className="catalog-manage-row" key={item.id}><div><strong>{item.name}</strong><small>{kindLabel[item.item_type]} · {moneySAR(item.indicative_price)}</small></div><button className="btn btn-quiet btn-sm" disabled={busyId === item.id} onClick={() => void toggleItem(item)}>{item.active ? 'إخفاء' : 'نشر'}</button></div>)}</section>
      <aside className="panel"><h2>إضافة عنصر <Plus size={17}/></h2><form className="stack" onSubmit={addItem}><label>الاسم<input value={name} minLength={2} maxLength={160} required onChange={e => setName(e.target.value)}/></label><label>النوع<select value={kind} onChange={e => setKind(e.target.value as CatalogItem['item_type'])}><option value="service">خدمة</option><option value="product">منتج</option><option value="rental">تأجير</option><option value="package">باقة</option></select></label><label>السعر الاسترشادي (ر.س)<input type="number" min="0" step="0.01" value={price} onChange={e => setPrice(e.target.value)}/></label><label>الوصف<textarea rows={3} maxLength={3000} value={description} onChange={e => setDescription(e.target.value)}/></label><button className="btn" type="submit" disabled={busy}>{busy ? 'جارٍ الحفظ...' : 'حفظ في الكتالوج'}</button></form><small>لن تظهر المنتجات للعامة قبل اعتماد المتجر.</small></aside></div>}
  </main>;
}
