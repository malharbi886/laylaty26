import { BookingWorkspace, CustomerBookings } from './BookingWorkspace';
import { Storefront, CustomerRequests, MerchantWorkbench } from './Commerce';
import { createContext, useContext, useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, NavLink, Navigate, Route, Routes, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, CalendarDays, CircleHelp, Search, ClipboardList, HeartHandshake, LogOut, Plus, ShieldCheck, Store as StoreIcon, Users, Wallet, PartyPopper, Sparkles } from 'lucide-react';
import { api, csrf, errorText, type Activity, type Event, type EventTask, type Invitation, type Page, type Store, type StoreDocument, type User } from './api';

type AuthContextValue = { user: User | null; refresh: () => Promise<void>; logout: () => Promise<void> };
const AuthContext = createContext<AuthContextValue | null>(null);
const useAuth = () => { const value = useContext(AuthContext); if (!value) throw new Error('Auth context missing'); return value; };

function Brand({ small = false }: { small?: boolean }) {
  return <Link to="/" className={'brand ' + (small ? 'brand-small' : '')} aria-label="ليلتي الرئيسية"><span className="brand-ar">ليلتي</span><span className="brand-en">MY NIGHT</span></Link>;
}
function Button({ children, loading, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { loading?: boolean }) {
  return <button {...props} disabled={Boolean(loading) || props.disabled} className={'btn ' + (props.className ?? '')}>{loading ? 'جارٍ التنفيذ...' : children}</button>;
}
function Alert({ message }: { message: string }) { return message ? <p className="alert" role="alert">{message}</p> : null; }

function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [ready, setReady] = useState(false);
  const refresh = async () => {
    try { const r = await api.get<User>('/api/v1/me'); setUser(r.data); }
    catch { setUser(null); }
    finally { setReady(true); }
  };
  useEffect(() => { void refresh(); }, []);
  const logout = async () => { await csrf(); await api.post('/auth/logout'); setUser(null); };
  if (!ready) return <div className="loading-state">جارٍ التحقق من الجلسة...</div>;
  return <AuthContext.Provider value={{ user, refresh, logout }}>{children}</AuthContext.Provider>;
}
function Protected({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  return user ? <>{children}</> : <Navigate to="/login" replace />;
}
function SiteHeader() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  return <header className="site-header"><div className="container header-inner"><Brand small />
    <nav className="nav" aria-label="التنقل الرئيسي"><NavLink to="/stores">المتاجر</NavLink>{user && <><NavLink to="/dashboard">لوحتي</NavLink><NavLink to="/requests">طلباتي</NavLink><NavLink to="/appointments">مواعيدي</NavLink><NavLink to="/merchant">متاجري</NavLink></>}</nav>
    <div className="header-actions">{user ? <><span className="welcome">{user.name}</span><button className="text-button" onClick={async () => { try { await logout(); navigate('/'); } catch { /* stay signed in on failure */ } }}><LogOut size={17}/> خروج</button></> : <Link className="btn btn-sm" to="/login">دخول</Link>}</div>
  </div></header>;
}
function Layout({ children }: { children: ReactNode }) { return <div className="site"><SiteHeader />{children}<footer className="footer container">ليلتي | MY NIGHT <span>نسخة تأسيس تجريبية — لا تتضمن مدفوعات فعلية</span></footer></div>; }
function Home() {
  return <Layout><div className="hero"><div className="container hero-inner"><p className="eyebrow">منصتك لكل لحظة تستحق الاحتفاء</p><h1>من أول فكرة...<br/><em>إلى أجمل ليلة.</em></h1><p className="hero-desc">خطط لمناسبتك، تعاون مع من تحب، وتابع المهام والمتاجر في تجربة واحدة أكثر هدوءًا وتنظيمًا.</p><div className="hero-actions"><Link to="/register" className="btn btn-gold">أنشئ مناسبتك <ArrowLeft size={18}/></Link><Link className="btn btn-outline" to="/stores">استكشف المتاجر</Link></div><div className="hero-features"><span><CalendarDays size={17}/> مناسباتك</span><span><ClipboardList size={17}/> مهامك</span><span><HeartHandshake size={17}/> تعاون العائلة</span></div></div><div className="hero-decor" aria-hidden="true"><div className="arch arch-one"/><div className="arch arch-two"/><div className="star">✦</div></div></div>
    <section className="container intro-grid"><div className="intro-card"><PartyPopper/><h3>كل مناسبة لها رحلتها</h3><p>رتّب احتياجات المناسبة وفق تاريخها وأولوياتها.</p></div><div className="intro-card"><StoreIcon/><h3>متاجر متخصصة</h3><p>اكتشف الخدمات المناسبة، والمتاجر الجديدة بانتظار اعتماد الإدارة.</p></div><div className="intro-card"><ShieldCheck/><h3>بيانات مستقلة</h3><p>صلاحيات منفصلة ومراجعة قبل أي تشغيل تجاري.</p></div></section>
  </Layout>;
}
function AuthPage({ mode }: { mode: 'login' | 'register' }) {
  const [name, setName] = useState(''); const [email, setEmail] = useState(''); const [password, setPassword] = useState(''); const [confirm, setConfirm] = useState('');
  const [loading, setLoading] = useState(false); const [error, setError] = useState(''); const { refresh } = useAuth(); const navigate = useNavigate();
  async function submit(e: FormEvent) {
    e.preventDefault(); setError(''); setLoading(true);
    try { await csrf(); await api.post(mode === 'login' ? '/auth/login' : '/auth/register', mode === 'login' ? { email, password } : { name, email, password, password_confirmation: confirm }); await refresh(); navigate('/dashboard'); }
    catch (err) { setError(errorText(err)); } finally { setLoading(false); }
  }
  return <Layout><main className="auth-wrap"><div className="auth-side"><span className="eyebrow">MY NIGHT</span><h2>ليلتك تبدأ<br/>بخطوة جميلة</h2><p>أهلاً بك في عالم ليلتي.</p></div><div className="auth-card"><h1>{mode === 'register' ? 'إنشاء عضوية جديدة' : 'تسجيل الدخول'}</h1><p className="muted">{mode === 'register' ? 'أنشئ حسابك وابدأ تخطيط مناسبتك.' : 'تابع مناسباتك ومهامك من مكان واحد.'}</p><form onSubmit={submit} className="stack">{mode === 'register' && <label>الاسم الكامل<input value={name} onChange={e => setName(e.target.value)} required minLength={2} maxLength={120}/></label>}<label>البريد الإلكتروني<input type="email" autoComplete="email" value={email} onChange={e => setEmail(e.target.value)} required /></label><label>كلمة المرور<input type="password" autoComplete={mode === 'register' ? 'new-password' : 'current-password'} value={password} onChange={e => setPassword(e.target.value)} minLength={mode === 'register' ? 12 : 1} required /></label>{mode === 'register' && <label>تأكيد كلمة المرور<input type="password" autoComplete="new-password" value={confirm} onChange={e => setConfirm(e.target.value)} required /></label>}<Alert message={error}/><Button loading={loading} type="submit">{mode === 'register' ? 'إنشاء العضوية' : 'تسجيل الدخول'}</Button></form><p className="auth-switch">{mode === 'register' ? 'لديك حساب؟' : 'ليس لديك حساب؟'} <Link to={mode === 'register' ? '/login' : '/register'}>{mode === 'register' ? 'دخول' : 'إنشاء حساب'}</Link></p></div></main></Layout>;
}
function SectionTitle({ tag, title, intro, action }: { tag?: string; title: string; intro?: string; action?: ReactNode }) { return <div className="section-head"><div>{tag && <p className="eyebrow dark">{tag}</p>}<h1>{title}</h1>{intro && <p className="muted">{intro}</p>}</div>{action}</div>; }
function Dashboard() {
  const { user } = useAuth(); const [events, setEvents] = useState<Event[]>([]); const [invites, setInvites] = useState<Invitation[]>([]); const [staffInvites, setStaffInvites] = useState<{id:number;store:{name:string};branch:{name:string};employee_number:string;role:string}[]>([]); const [error, setError] = useState('');
  const load = async () => { try { const [a, b] = await Promise.all([api.get<Page<Event>>('/api/v1/events'), api.get<Page<Invitation>>('/api/v1/invitations')]); setEvents(a.data.data); setInvites(b.data.data); const c=await api.get<typeof staffInvites>('/api/v1/my/staff-invitations');setStaffInvites(c.data); } catch (err) { setError(errorText(err)); } };
  useEffect(() => { void load(); }, []);
  async function accept(id: number) { try { await csrf(); await api.post(`/api/v1/invitations/${id}/accept`); await load(); } catch (err) { setError(errorText(err)); } }
  async function staffRespond(id:number,answer:'accept'|'decline'){try{await api.post(`/api/v1/my/staff-invitations/${id}/${answer}`);await load();}catch(err){setError(errorText(err));}}
  return <Layout><main className="container content"><SectionTitle tag="مساحة العميل" title={`أهلًا بك، ${user?.name ?? ''}`} intro="كل لحظاتك المهمة، مرتبة في مكان واحد." action={<Link className="btn" to="/events/new"><Plus size={17}/> مناسبة جديدة</Link>}/><div className="stat-grid"><div className="stat"><CalendarDays/><span>المناسبات</span><strong>{events.length}</strong></div><div className="stat"><ClipboardList/><span>مهام مسجلة</span><strong>{events.reduce((s,e) => s + (e.tasks_count ?? 0), 0)}</strong></div><div className="stat"><Users/><span>دعوات معلّقة</span><strong>{invites.length}</strong></div><div className="stat muted-stat"><Wallet/><span>المدفوعات</span><strong className="mini-text">غير مفعّلة</strong></div></div><Alert message={error}/>{staffInvites.length > 0 && <section className="panel"><h2>دعوات الانضمام إلى فرق المتاجر</h2>{staffInvites.map(inv=><div className="item-line" key={inv.id}><div><strong>{inv.store?.name}</strong><small>{inv.branch?.name} · رقم الموظف {inv.employee_number} · {inv.role}</small></div><div className="request-actions"><Button className="btn-sm" onClick={()=>void staffRespond(inv.id,'accept')}>قبول</Button><button className="btn btn-quiet btn-sm" onClick={()=>void staffRespond(inv.id,'decline')}>رفض</button></div></div>)}</section>}{invites.length > 0 && <section className="panel"><h2>دعوات الانضمام إلى المناسبات</h2>{invites.map(inv => <div key={inv.id} className="item-line"><span>دعوة لمشاركة المناسبة: <b>{inv.event.title}</b></span><Button onClick={() => void accept(inv.id)} className="btn-sm">قبول الدعوة</Button></div>)}</section>}<section className="panel"><div className="panel-header"><h2>مناسباتك</h2><Link to="/events/new">إضافة مناسبة <Plus size={15}/></Link></div>{events.length ? <div className="events-grid">{events.map(event => <Link className="event-card" key={event.id} to={`/events/${event.id}`}><div className="event-card-icon"><CalendarDays/></div><h3>{event.title}</h3><p>{event.city || 'الموقع غير محدد'} · {event.event_date || 'التاريخ غير محدد'}</p><span>{event.tasks_count ?? 0} مهمة <ArrowLeft size={16}/></span></Link>)}</div> : <div className="empty-state"><Sparkles/><h3>هنا تبدأ رحلتك</h3><p>لم تُنشئ مناسبة بعد. أضف أول مناسبة لتبدأ التخطيط.</p><Link to="/events/new" className="btn">إنشاء مناسبة</Link></div>}</section></main></Layout>;
}
function NewEvent() {
  const [title, setTitle] = useState(''); const [eventType, setEventType] = useState('wedding'); const [eventDate, setEventDate] = useState(''); const [city, setCity] = useState(''); const [budget, setBudget] = useState(''); const [error, setError] = useState(''); const [loading, setLoading] = useState(false); const navigate = useNavigate();
  async function submit(e: FormEvent) { e.preventDefault(); setLoading(true); setError(''); try { const r = await api.post<Event>('/api/v1/events', { title, event_type: eventType, event_date: eventDate || null, city: city || null, budget: budget === '' ? null : Number(budget) }); navigate(`/events/${r.data.id}`); } catch (err) { setError(errorText(err)); } finally { setLoading(false); } }
  return <Layout><main className="container content slim"><SectionTitle tag="خطوة البداية" title="أنشئ مناسبتك" intro="اختر الاسم والتاريخ. يمكنك تعديل التفاصيل لاحقًا."/><div className="panel"><form className="stack" onSubmit={submit}><label>اسم المناسبة<input value={title} onChange={e => setTitle(e.target.value)} placeholder="مثال: زفاف عبدالله ونورة" required minLength={2}/></label><label>نوع المناسبة<select value={eventType} onChange={e => setEventType(e.target.value)}><option value="wedding">زفاف</option><option value="engagement">خطوبة</option><option value="graduation">حفل تخرج</option><option value="birthday">عيد ميلاد</option><option value="other">مناسبة أخرى</option></select></label><div className="form-row"><label>تاريخ المناسبة<input type="date" value={eventDate} onChange={e => setEventDate(e.target.value)}/></label><label>المدينة<input value={city} onChange={e => setCity(e.target.value)} placeholder="المدينة المنورة"/></label></div><label>الميزانية التقديرية (ريال) — اختيارية<input type="number" min="0" step="0.01" value={budget} onChange={e => setBudget(e.target.value)}/><small>للتخطيط فقط، ولا تمثل رصيد محفظة أو أموالًا محفوظة لدى ليلتي.</small></label><Alert message={error}/><Button loading={loading} type="submit">إنشاء المناسبة <ArrowLeft size={17}/></Button></form></div></main></Layout>;
}
function EventDetails() {
  const { id } = useParams(); const { user } = useAuth(); const [event, setEvent] = useState<Event | null>(null); const [title, setTitle] = useState(''); const [membership, setMembership] = useState(''); const [error, setError] = useState(''); const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false); const [draggingId, setDraggingId] = useState<number | null>(null);
  const load = async () => { try { const r = await api.get<Event>(`/api/v1/events/${id}`); setEvent(r.data); } catch (err) { setError(errorText(err)); } };
  useEffect(() => { void load(); }, [id]);
  async function addTask(e: FormEvent) { e.preventDefault(); setBusy(true); setError(''); try { await api.post(`/api/v1/events/${id}/tasks`, { title }); setTitle(''); await load(); } catch (err) { setError(errorText(err)); } finally { setBusy(false); } }
  async function taskStatus(task: EventTask, status: EventTask['status']) { setError(''); try { await api.patch(`/api/v1/events/${id}/tasks/${task.id}`, { status }); await load(); } catch (err) { setError(errorText(err)); } }
  async function invite(e: FormEvent) { e.preventDefault(); setBusy(true); setMessage(''); setError(''); try { await api.post(`/api/v1/events/${id}/invitations`, { membership_number: membership }); setMessage('تم تسجيل الدعوة؛ ستظهر للعضو عند تسجيل دخوله.'); setMembership(''); } catch (err) { setError(errorText(err)); } finally { setBusy(false); } }
  async function moveTask(fromId: number, toId: number) {
    if (!event || fromId === toId || event.owner_id !== user?.id) return;
    const ids = (event.tasks ?? []).map(t => t.id);
    const from = ids.indexOf(fromId); const to = ids.indexOf(toId);
    if (from < 0 || to < 0) return;
    ids.splice(from, 1); ids.splice(to, 0, fromId);
    setError('');
    try { await api.put(`/api/v1/events/${id}/tasks/order`, { task_ids: ids }); await load(); }
    catch (err) { setError(errorText(err)); }
    finally { setDraggingId(null); }
  }
  if (!event) return <Layout><main className="container content"><Alert message={error}/>{!error && <p>تحميل المناسبة...</p>}</main></Layout>;
  const owner = event.owner_id === user?.id; // Runtime owner_id is sent by the API, see api.ts.
  const tasks = event.tasks ?? []; const done = tasks.filter(t => t.status === 'completed').length;
  return <Layout><main className="container content"><SectionTitle tag="مركز المناسبة" title={event.title} intro={`${event.city || 'المدينة غير محددة'} · ${event.event_date || 'لم يتم تحديد التاريخ'}`} action={<Link to="/stores" className="btn btn-quiet">تصفح المتاجر <ArrowLeft size={15}/></Link>}/><div className="progress-panel"><div><p className="muted">تقدم التجهيز</p><strong>{tasks.length ? Math.round(done * 100 / tasks.length) : 0}%</strong><p>{done} من {tasks.length} مهمة مكتملة</p></div><div className="progress-track"><div style={{ width: `${tasks.length ? done * 100 / tasks.length : 0}%` }}/></div></div><Alert message={error}/>{message && <p className="success-note">{message}</p>}<div className="two-columns"><section className="panel"><h2>مهام المناسبة</h2>{owner && <small>اسحب المهمة لترتيبها حسب الأولوية؛ التغيير يُحفظ لجميع المشاركين.</small>}{tasks.length === 0 && <p className="muted">لا توجد مهام بعد.</p>}{tasks.map(t => <div className="task-row" key={t.id} draggable={owner} onDragStart={() => owner && setDraggingId(t.id)} onDragOver={e => { if (owner) e.preventDefault(); }} onDrop={e => { e.preventDefault(); if (draggingId != null) void moveTask(draggingId, t.id); }} onDragEnd={() => setDraggingId(null)}><span className={'status-dot ' + t.status}/><div><strong>{t.title}</strong><small>{t.status === 'completed' ? 'مكتملة' : t.status === 'in_progress' ? 'قيد التنفيذ' : 'بانتظار التنفيذ'}</small>{t.activity?.slug && <Link to={`/stores?activity=${encodeURIComponent(t.activity.slug)}`} className="task-store-link">استعرض متاجر {t.activity.name_ar} <ArrowLeft size={13}/></Link>}</div>{owner && <select aria-label={`حالة المهمة ${t.title}`} value={t.status} onChange={e => void taskStatus(t, e.target.value as EventTask['status'])}><option value="pending">بانتظار التنفيذ</option><option value="in_progress">قيد التنفيذ</option><option value="completed">مكتملة</option></select>}</div>)}{owner && <form className="inline-form" onSubmit={addTask}><input aria-label="اسم المهمة الجديدة" value={title} onChange={e => setTitle(e.target.value)} placeholder="أضف مهمة جديدة" required minLength={2}/><Button type="submit" loading={busy}><Plus size={18}/> إضافة</Button></form>}</section><aside className="stack"><section className="panel"><h2>بيانات المناسبة</h2><p className="muted">الميزانية التقديرية</p><strong className="number-large">{!owner ? 'خاصة بمالك المناسبة' : event.budget != null ? Number(event.budget).toLocaleString('ar-SA') + ' ر.س' : 'غير محددة'}</strong><small>معلومة للتخطيط فقط — لا توجد محفظة مالية مفعّلة.</small></section><section className="panel"><h2>المشاركة بالعضوية</h2><p className="muted">ادعُ شخصًا برقم عضويته ليشارك بعد قبول الدعوة.</p>{owner ? <form onSubmit={invite} className="stack"><label>رقم العضوية<input value={membership} onChange={e => setMembership(e.target.value)} placeholder="LY-000000002" required /></label><Button loading={busy} type="submit">إرسال الدعوة</Button></form> : <p className="muted">أنت عضو مشارك؛ دعوات الأعضاء متاحة لصاحب المناسبة.</p>}</section></aside></div></main></Layout>;
}
function StoresPage() {
  const [stores, setStores] = useState<Store[]>([]);
  const [activities, setActivities] = useState<Activity[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [params, setParams] = useSearchParams();
  const filter = params.get('activity') ?? '';
  const q = params.get('q') ?? '';
  const [search, setSearch] = useState(q);
  useEffect(() => {
    void api.get<Activity[]>('/api/v1/activities')
      .then(r => setActivities(r.data))
      .catch(err => setError(errorText(err)));
  }, []);
  useEffect(() => {
    const handle = window.setTimeout(() => {
      const next = search.trim();
      if (next === q) return;
      if (next.length === 1) return; // Wait for at least two characters.
      setPage(1);
      setParams(old => {
        const updated = new URLSearchParams(old);
        if (next) updated.set('q', next); else updated.delete('q');
        return updated;
      }, { replace: true });
    }, 300);
    return () => window.clearTimeout(handle);
  }, [search, q, setParams]);
  useEffect(() => {
    const controller = new AbortController();
    const query = new URLSearchParams({ page: String(page) });
    if (filter) query.set('activity', filter);
    if (q.length >= 2) query.set('q', q);
    setLoading(true); setError('');
    void api.get<Page<Store>>(`/api/v1/stores?${query.toString()}`, { signal: controller.signal })
      .then(r => { setStores(r.data.data); setLastPage(r.data.last_page); })
      .catch(err => {
        if (!controller.signal.aborted) setError(errorText(err));
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [filter, q, page]);
  const setFilter = (value: string) => {
    setPage(1);
    const updated = new URLSearchParams(params);
    if (value) updated.set('activity', value); else updated.delete('activity');
    setParams(updated);
  };
  return <Layout><main className="container content commerce-page">
    <SectionTitle tag="سوق ليلتي" title="اكتشف متاجر المناسبات" intro="ابحث عن المتجر أو اختر نشاطًا. فقط المتاجر المعتمدة تظهر للزوار." />
    <div className="market-search"><Search size={20}/><input aria-label="البحث عن متجر" placeholder="ابحث باسم المتجر أو نوع خدماته..." value={search} onChange={e => setSearch(e.target.value)} /></div>
    <div className="filters" aria-label="تصفية حسب النشاط"><button className={!filter ? 'filter active' : 'filter'} onClick={() => setFilter('')}>جميع الأنشطة</button>{activities.map(a => <button key={a.id} className={filter === a.slug ? 'filter active' : 'filter'} onClick={() => setFilter(a.slug)}>{a.name_ar}</button>)}</div>
    <Alert message={error}/>
    {loading && <div className="commerce-skeleton" aria-label="جارٍ البحث عن المتاجر"/>}
    {!loading && <div className="events-grid" aria-live="polite">{stores.map(s => <article className="event-card store-tile" key={s.id}><div className="event-card-icon"><StoreIcon/></div><h3>{s.name}</h3><p>{s.activity?.name_ar}</p><Link className="store-open-link" to={`/stores/${s.slug}`}>عرض المتجر والخدمات <ArrowLeft size={16}/></Link></article>)}</div>}
    {!loading && stores.length === 0 && <div className="empty-state"><StoreIcon/><h3>لا توجد متاجر مطابقة</h3><p>جرّب اسمًا آخر أو اختر نشاطًا مختلفًا.</p><button className="btn btn-quiet" onClick={() => { setSearch(''); setParams({}); setPage(1); }}>إزالة عوامل التصفية</button></div>}
    {!loading && lastPage > 1 && <nav aria-label="صفحات المتاجر" className="market-pagination"><button className="btn btn-quiet btn-sm" disabled={page <= 1} onClick={() => setPage(p => p - 1)}>السابق</button><span>صفحة {page} من {lastPage}</span><button className="btn btn-quiet btn-sm" disabled={page >= lastPage} onClick={() => setPage(p => p + 1)}>التالي</button></nav>}
  </main></Layout>;
}

function StoreDocuments({ store }: { store: Store }) {
  const { user } = useAuth();
  const [documents, setDocuments] = useState<StoreDocument[]>([]);
  const [docType, setDocType] = useState('commercial_registration');
  const [file, setFile] = useState<File | null>(null);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [loading, setLoading] = useState(false);
  const load = async () => { const r = await api.get<StoreDocument[]>(`/api/v1/my/stores/${store.id}/documents`); setDocuments(r.data); };
  useEffect(() => { if (user?.id === store.owner_id) void load().catch(err => setError(errorText(err))); }, [store.id, store.owner_id, user?.id]);
  if (user?.id !== store.owner_id) return null;
  async function upload(e: FormEvent) {
    e.preventDefault(); if (!file) return;
    setLoading(true); setError(''); setMessage('');
    try {
      const data = new FormData(); data.append('document_type', docType); data.append('document', file);
      await api.post(`/api/v1/my/stores/${store.id}/documents`, data);
      setFile(null); setMessage('حُفظ المستند في التخزين الخاص وينتظر المراجعة.'); await load();
    } catch (err) { setError(errorText(err)); } finally { setLoading(false); }
  }
  return <div className="document-panel"><p className="muted">مستندات التحقق الخاصة بـ {store.name}</p><Alert message={error}/>{message && <p className="success-note">{message}</p>}{documents.map(d => <div className="document-item" key={d.id}><span>{d.original_name} · {d.review_status === 'pending' ? 'بانتظار المراجعة' : d.review_status}</span><a href={`/api/v1/my/stores/${store.id}/documents/${d.id}/download`} download>تنزيل</a></div>)}<form onSubmit={upload} className="document-form"><label>نوع المستند<select value={docType} onChange={e => setDocType(e.target.value)}><option value="commercial_registration">السجل التجاري</option><option value="freelance_certificate">وثيقة العمل الحر</option></select></label><label>المستند (PDF أو صورة، حتى 5 ميجابايت)<input type="file" accept=".pdf,.png,.jpg,.jpeg" onChange={e => setFile(e.target.files?.[0] ?? null)} required /></label><Button type="submit" loading={loading} disabled={!file || !['pending','rejected'].includes(store.status)}>رفع مستند التحقق</Button></form><small>تُخزن المستندات بشكل خاص. الرفع لا يعني اعتماد المتجر تلقائيًا.</small></div>;
}

function MerchantPage() {
  const [stores, setStores] = useState<Store[]>([]); const [activities, setActivities] = useState<Activity[]>([]); const [name, setName] = useState(''); const [slug, setSlug] = useState(''); const [activityId, setActivityId] = useState(''); const [error, setError] = useState(''); const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const load = async () => { const [a,b] = await Promise.all([api.get<Page<Store>>('/api/v1/my/stores'), api.get<Activity[]>('/api/v1/activities')]); setStores(a.data.data); setActivities(b.data); };
  useEffect(() => { void load().catch(err => setError(errorText(err))); }, []);
  async function submit(e: FormEvent) { e.preventDefault(); setError(''); setMessage(''); setBusy(true); try { await api.post('/api/v1/my/stores', {name,slug,activity_id:Number(activityId)}); setName(''); setSlug(''); setActivityId(''); setMessage('تم إنشاء طلب المتجر بنجاح، وهو بانتظار الاعتماد الإداري.'); await load(); } catch (err) { setError(errorText(err)); } finally { setBusy(false); } }
  return <Layout><main className="container content"><SectionTitle tag="ليلتي للأعمال" title="إدارة متاجرك" intro="أنشئ طلب متجر مبدئيًا؛ لن يظهر للعامة قبل الاعتماد."/><Alert message={error}/>{message && <p className="success-note">{message}</p>}<div className="two-columns"><section className="panel"><h2>متاجري</h2>{stores.length ? stores.map(s => <div className="merchant-store-entry" key={s.id}><div className="item-line"><div><strong>{s.name}</strong><small>{s.activity?.name_ar}</small></div><span className="status-label">{s.status === 'approved' ? 'معتمد' : 'بانتظار الاعتماد'}</span></div><div className="merchant-workbench-link"><Link className="btn btn-quiet btn-sm" to={`/merchant/stores/${s.id}`}>إدارة الطلبات والخدمات <ArrowLeft size={15}/></Link></div><StoreDocuments store={s}/></div>) : <p className="muted">لا توجد متاجر مرتبطة بحسابك بعد.</p>}</section><aside className="panel"><h2>طلب إنشاء متجر</h2><form onSubmit={submit} className="stack"><label>اسم المتجر<input value={name} onChange={e => setName(e.target.value)} required minLength={2}/></label><label>اسم الرابط (بالإنجليزية)<input dir="ltr" value={slug} onChange={e => setSlug(e.target.value.toLowerCase())} placeholder="flora-events" pattern="[a-z0-9]+(-[a-z0-9]+)*" required/></label><label>نشاط المتجر<select value={activityId} onChange={e => setActivityId(e.target.value)} required><option value="">اختر النشاط</option>{activities.map(a => <option key={a.id} value={a.id}>{a.name_ar}</option>)}</select></label><Button loading={busy} type="submit">تقديم الطلب</Button></form><small>القاعات لا تستخدم كاشير. تفعيل عمليات البيع سيأتي بعد استكمال النظام المالي.</small></aside></div></main></Layout>;
}
function StorefrontRoute() { const { user } = useAuth(); return <Layout><Storefront userId={user?.id ?? null}/></Layout>; }
function NotFound() { return <Layout><main className="container content"><div className="empty-state"><CircleHelp/><h2>الصفحة غير موجودة</h2><Link to="/" className="btn">العودة للرئيسية</Link></div></main></Layout>; }
export default function App() {
  return <AuthProvider><Routes><Route path="/" element={<Home/>}/><Route path="/register" element={<AuthPage mode="register"/>}/><Route path="/login" element={<AuthPage mode="login"/>}/><Route path="/stores" element={<StoresPage/>}/><Route path="/stores/:slug" element={<StorefrontRoute/>}/><Route path="/requests" element={<Protected><Layout><CustomerRequests/></Layout></Protected>}/><Route path="/appointments" element={<Protected><Layout><CustomerBookings/></Layout></Protected>}/><Route path="/merchant/stores/:id/schedule" element={<Protected><Layout><BookingWorkspace/></Layout></Protected>}/><Route path="/merchant/stores/:id" element={<Protected><Layout><MerchantWorkbench/></Layout></Protected>}/><Route path="/dashboard" element={<Protected><Dashboard/></Protected>}/><Route path="/events/new" element={<Protected><NewEvent/></Protected>}/><Route path="/events/:id" element={<Protected><EventDetails/></Protected>}/><Route path="/merchant" element={<Protected><MerchantPage/></Protected>}/><Route path="*" element={<NotFound/>}/></Routes></AuthProvider>;
}
