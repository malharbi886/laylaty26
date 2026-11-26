import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, CalendarClock, CalendarDays, CheckCircle2, Clock3, MapPin, Plus, ShieldCheck, Users, XCircle } from 'lucide-react';
import { api, errorText, riyadhDate, riyadhTime, type AppointmentBooking, type BookingResource, type ServiceRequest, type Page, type Store, type StoreBranch, type StoreStaff } from './api';

type Mode = 'calendar' | 'resources' | 'team';
const todaySaudi = () => new Intl.DateTimeFormat('en-CA', {timeZone:'Asia/Riyadh',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const category: Record<BookingResource['kind'],string> = {staff_slot:'موعد موظف',room:'غرفة / مقعد',equipment:'معدات',service_slot:'موعد خدمة'};
function Message({error,info}:{error:string;info:string}) {return <div aria-live="polite">{error && <div role="alert" className="alert">{error}</div>}{info && <div className="success-note">{info}</div>}</div>}

export function BookingWorkspace() {
  const {id} = useParams(); const base = `/api/v1/my/stores/${id}`;
  const [store,setStore]=useState<Store|null>(null);
  const [branches,setBranches]=useState<StoreBranch[]>([]);
  const [branch,setBranch]=useState('');
  const [date,setDate]=useState(todaySaudi());
  const [resources,setResources]=useState<BookingResource[]>([]);
  const [bookings,setBookings]=useState<AppointmentBooking[]>([]);
  const [requests,setRequests]=useState<ServiceRequest[]>([]);
  const [staff,setStaff]=useState<StoreStaff[]>([]);
  const [mode,setMode]=useState<Mode>('calendar');
  const [busy,setBusy]=useState(false); const [loading,setLoading]=useState(true);
  const [error,setError]=useState(''); const [info,setInfo]=useState('');
  const [branchName,setBranchName]=useState(''); const [branchCity,setBranchCity]=useState('');
  const [resourceName,setResourceName]=useState(''); const [resourceKind,setResourceKind]=useState<BookingResource['kind']>('service_slot');
  const [serviceId,setServiceId]=useState(''); const [resourceId,setResourceId]=useState('');
  const [startTime,setStartTime]=useState('10:00'); const [endTime,setEndTime]=useState('11:00');
  const [memberNumber,setMemberNumber]=useState(''); const [employeeNumber,setEmployeeNumber]=useState('');
  const [role,setRole]=useState('scheduler');
  const [editingId,setEditingId]=useState<number|null>(null);

  const refreshBranches=useCallback(async()=>{
    const r=await api.get<StoreBranch[]>(`${base}/branches`);
    setBranches(r.data);
    setBranch(current=>r.data.some(x=>String(x.id)===current)?current:String(r.data.find(x=>x.active)?.id??''));
  },[base]);
  const refreshDay=useCallback(async()=>{
    if(!branch) {setBookings([]);setResources([]);return;}
    const [a,b]=await Promise.all([
      api.get<BookingResource[]>(`${base}/resources`,{params:{branch_id:branch}}),
      api.get<AppointmentBooking[]>(`${base}/bookings`,{params:{branch_id:branch,date}}),
    ]);
    setResources(a.data);setBookings(b.data);
  },[base,branch,date]);
  useEffect(()=>{
    let mounted=true;
    setLoading(true);
    Promise.all([api.get<Store>(base),api.get<Page<ServiceRequest>>(`${base}/requests`),api.get<StoreBranch[]>(`${base}/branches`)]).then(([a,b,c])=>{
      if(!mounted)return;
      setStore(a.data);setRequests(b.data.data);setBranches(c.data);
      setBranch(current=>current || String(c.data.find(x=>x.active)?.id??''));
    }).catch(e=>mounted&&setError(errorText(e))).finally(()=>mounted&&setLoading(false));
    return ()=>{mounted=false};
  },[base]);
  useEffect(()=>{let mounted=true; if(!branch){setBookings([]);setResources([]);return;}
    void Promise.all([
      api.get<BookingResource[]>(`${base}/resources`,{params:{branch_id:branch}}),
      api.get<AppointmentBooking[]>(`${base}/bookings`,{params:{branch_id:branch,date}}),
    ]).then(([a,b])=>{if(mounted){setResources(a.data);setBookings(b.data);}}).catch(e=>mounted&&setError(errorText(e)));
    return ()=>{mounted=false};
  },[base,branch,date]);
  useEffect(()=>{if(mode!=='team'||!store)return;void api.get<StoreStaff[]>(`${base}/staff`).then(r=>setStaff(r.data)).catch(()=>setStaff([]));},[base,mode,store]);
  const branchLabel=branches.find(x=>String(x.id)===branch)?.name??'غير محدد';
  const activeResources=resources.filter(x=>x.active);
  const validRequests=requests.filter(r=>['confirmed','in_progress'].includes(r.status));
  const calendarByResource=useMemo(()=>new Map(resources.map(resource=>[resource.id, bookings.filter(b=>b.booking_resource_id===resource.id&&b.status==='confirmed').sort((a,b)=>a.start_at.localeCompare(b.start_at))])),[resources,bookings]);
  const confirmedCount=bookings.filter(b=>b.status==='confirmed').length;

  async function save(action:()=>Promise<unknown>, success:string, then?:()=>void){
    setBusy(true);setError('');setInfo('');
    try{await action();setInfo(success);then?.();await Promise.all([refreshDay(),refreshBranches()]);}
    catch(e){setError(errorText(e));}
    finally{setBusy(false);}
  }
  async function addBranch(e:FormEvent){e.preventDefault();await save(()=>api.post(`${base}/branches`,{name:branchName,city:branchCity||null}),'أُضيف الفرع بنجاح.',()=>{setBranchName('');setBranchCity('');});}
  async function addResource(e:FormEvent){e.preventDefault();await save(()=>api.post(`${base}/resources`,{branch_id:Number(branch),name:resourceName,kind:resourceKind}),'أُضيف المورد إلى الفرع.',()=>setResourceName(''));}
  async function addBooking(e:FormEvent){e.preventDefault();await save(()=>editingId?api.patch(`${base}/bookings/${editingId}/reschedule`,{booking_resource_id:Number(resourceId),date,start_time:startTime,end_time:endTime}):api.post(`${base}/bookings`,{service_request_id:Number(serviceId),booking_resource_id:Number(resourceId),date,start_time:startTime,end_time:endTime}),editingId?'أُعيدت جدولة الموعد.':'تم تسجيل الموعد المؤكد.',()=>{setEditingId(null);setServiceId('');});}
  async function changeStatus(b:AppointmentBooking,status:'completed'|'cancelled'){
    await save(()=>api.patch(`${base}/bookings/${b.id}/status`,{status}),status==='cancelled'?'أُلغي الحجز وأصبح مورده متاحًا.':'اكتمل الموعد بنجاح.');
  }
  async function inviteStaff(e:FormEvent){e.preventDefault();await save(()=>api.post(`${base}/staff/invitations`,{membership_number:memberNumber,employee_number:employeeNumber,branch_id:Number(branch),role}),'أُرسلت دعوة الموظف، ولن يُمنح صلاحيات حتى يقبلها.',()=>{setMemberNumber('');setEmployeeNumber('');});}
  function editBooking(b:AppointmentBooking){setMode('calendar');setEditingId(b.id);setResourceId(String(b.booking_resource_id));setDate(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Riyadh',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date(b.start_at)));setStartTime(new Date(b.start_at).toLocaleTimeString('en-GB',{timeZone:'Asia/Riyadh',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}));setEndTime(new Date(b.end_at).toLocaleTimeString('en-GB',{timeZone:'Asia/Riyadh',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}));document.getElementById('booking-editor')?.scrollIntoView({behavior:'smooth',block:'center'});}
  return <main className="container content commerce-page booking-page">
    <div className="breadcrumbs"><Link to="/merchant">متاجري</Link><ArrowLeft size={14}/><Link to={`/merchant/stores/${id}`}>{store?.name||'لوحة المتجر'}</Link><ArrowLeft size={14}/>التشغيل والحجوزات</div>
    <section className="booking-hero">
      <div><div className="booking-kicker"><CalendarClock size={15}/> Laylaty Operations</div><h1>التقويم وعمليات الفروع</h1><p>إدارة أوقات الخدمة والموظفين من مكان واحد، مع منع الحجوزات المتعارضة.</p></div>
      <div className="booking-highlight"><span>الحجوزات المؤكدة في اليوم</span><strong>{confirmedCount}</strong><small>فرع {branchLabel}</small></div>
    </section>
    <Message error={error} info={info}/>
    {loading&&<div className="commerce-skeleton" aria-label="جارٍ تحميل جدول الحجوزات"/>}
    {!loading&&<>
      <div className="booking-toolbar">
        <label><MapPin size={15}/> الفرع<select value={branch} onChange={e=>{setBranch(e.target.value);setEditingId(null);}}><option value="">اختر الفرع</option>{branches.map(b=><option key={b.id} value={b.id}>{b.name}{!b.active?' (غير نشط)':''}</option>)}</select></label>
        <label><CalendarDays size={15}/> اليوم<input type="date" value={date} onChange={e=>setDate(e.target.value)}/></label>
        <span className="booking-zone"><Clock3 size={15}/> التوقيت: الرياض (UTC+3)</span>
      </div>
      <div className="commerce-tabs booking-tabs" role="tablist" aria-label="إدارة التشغيل">
        <button role="tab" aria-selected={mode==='calendar'} className={mode==='calendar'?'active':''} onClick={()=>setMode('calendar')}><CalendarDays size={18}/>جدول الحجوزات</button>
        <button role="tab" aria-selected={mode==='resources'} className={mode==='resources'?'active':''} onClick={()=>setMode('resources')}><MapPin size={18}/>الفروع والموارد</button>
        <button role="tab" aria-selected={mode==='team'} className={mode==='team'?'active':''} onClick={()=>setMode('team')}><Users size={18}/>فريق العمل</button>
      </div>
      {mode==='calendar'&&<div className="booking-layout">
        <section className="booking-lanes panel">
          <div className="panel-header"><div><h2>جدول {branchLabel}</h2><p className="muted">المواعيد المشغولة فقط. الأوقات الأخرى تحتاج مراجعة ساعات العمل.</p></div><span className="soft-pill">{date}</span></div>
          {!branch&&<p className="commerce-info">أنشئ فرعًا واختره لعرض التقويم.</p>}
          {resources.map(resource=><div className="booking-lane" key={resource.id}>
            <div className="booking-lane-title"><strong>{resource.name}</strong><small>{category[resource.kind]} · {resource.active?'نشط':'متوقف'}</small></div>
            <div className="booking-lane-entries">{(calendarByResource.get(resource.id)||[]).length===0?<span className="booking-lane-empty">لا توجد حجوزات مؤكدة في هذا اليوم</span>:(calendarByResource.get(resource.id)||[]).map(b=><article className="booking-slot" key={b.id}>
              <div><strong>{riyadhTime(b.start_at)} — {riyadhTime(b.end_at)}</strong><small>حجز #{b.id} · طلب #{b.service_request_id}</small></div>
              <div className="booking-slot-actions"><button className="text-button" onClick={()=>editBooking(b)}>إعادة جدولة</button><button className="text-button danger" disabled={busy} onClick={()=>void changeStatus(b,'cancelled')}>إلغاء</button><button className="text-button" disabled={busy} onClick={()=>void changeStatus(b,'completed')}>مكتمل</button></div>
            </article>)}</div>
          </div>)}
          {!resources.length&&branch&&<div className="empty-state"><CalendarClock/><h3>لا توجد موارد حجز</h3><p>أضف موظفًا أو غرفة أو محطة خدمة من تبويب الموارد أولًا.</p></div>}
        </section>
        <aside className="panel booking-editor" id="booking-editor"><h2>{editingId?'إعادة جدولة الحجز':'تأكيد موعد خدمة'}</h2><p className="muted">يجب قبول طلب العميل أولًا. سيمنع النظام تداخل مواعيد المورد.</p>
          <form onSubmit={addBooking} className="stack">
            {!editingId&&<label>الطلب المؤكد<select required value={serviceId} onChange={e=>setServiceId(e.target.value)}><option value="">اختر طلب العميل</option>{validRequests.map(r=><option key={r.id} value={r.id}>طلب #{r.id} — {r.catalog_item?.name||'خدمة'} · {r.event?.title||''}</option>)}</select></label>}
            <label>المورد<select required value={resourceId} onChange={e=>setResourceId(e.target.value)}><option value="">اختر مورد الحجز</option>{activeResources.map(r=><option key={r.id} value={r.id}>{r.name}</option>)}</select></label>
            <div className="form-row"><label>من<input required type="time" value={startTime} onChange={e=>setStartTime(e.target.value)} /></label><label>إلى<input required type="time" value={endTime} onChange={e=>setEndTime(e.target.value)} /></label></div>
            <button className="btn" disabled={busy||!branch||!resourceId||(!editingId&&!serviceId)} type="submit"><CheckCircle2 size={16}/>{busy?'جارٍ الحفظ...':editingId?'حفظ الموعد الجديد':'تأكيد الموعد'}</button>
            {editingId&&<button className="btn btn-quiet" type="button" onClick={()=>setEditingId(null)}>إلغاء التعديل</button>}
          </form><div className="booking-privacy"><ShieldCheck size={16}/> كل عملية تسجل رقم الموظف وتُفحص صلاحيات الفرع.</div>
        </aside>
      </div>}
      {mode==='resources'&&<div className="two-columns booking-forms">
        <section className="panel"><h2>موارد الحجز</h2><p className="muted">كل مورد يستقبل موعدًا واحدًا فقط في الوقت نفسه.</p>{resources.map(r=><div className="catalog-manage-row" key={r.id}><div><strong>{r.name}</strong><small>{category[r.kind]}</small></div><span className="soft-pill">{r.active?'نشط':'موقوف'}</span></div>)}<form className="stack" onSubmit={addResource}><h3>إضافة مورد جديد</h3><label>اسم المورد<input required minLength={2} value={resourceName} onChange={e=>setResourceName(e.target.value)} placeholder="مثال: المصورة الأولى، غرفة 2"/></label><label>النوع<select value={resourceKind} onChange={e=>setResourceKind(e.target.value as BookingResource['kind'])}>{Object.entries(category).map(([value,label])=><option key={value} value={value}>{label}</option>)}</select></label><button className="btn" type="submit" disabled={busy||!branch}><Plus size={16}/>إضافة مورد</button></form></section>
        <section className="panel"><h2>الفروع</h2>{branches.map(b=><div className="catalog-manage-row" key={b.id}><div><strong>{b.name}</strong><small>{b.city||'لم تحدد المدينة'}</small></div><span className="soft-pill">{b.active?'نشط':'موقوف'}</span></div>)}<form className="stack" onSubmit={addBranch}><h3>إضافة فرع</h3><label>اسم الفرع<input required minLength={2} value={branchName} onChange={e=>setBranchName(e.target.value)}/></label><label>المدينة<input value={branchCity} onChange={e=>setBranchCity(e.target.value)}/></label><button className="btn" type="submit" disabled={busy}><Plus size={16}/>حفظ الفرع</button></form></section>
      </div>}
      {mode==='team'&&<div className="two-columns booking-forms"><section className="panel"><h2>الموظفون</h2>{staff.length?staff.map(s=><div className="catalog-manage-row" key={s.id}><div><strong>{s.user?.name||`موظف #${s.user_id}`}</strong><small>رقم الموظف {s.employee_number||'—'} · {s.role}</small></div><span className="soft-pill">{s.active?'نشط':'موقوف'}</span></div>):<p className="muted">لا توجد بيانات موظفين مرئية لهذا الحساب. إدارتها مخصصة لمالك المتجر.</p>}</section><aside className="panel"><h2>دعوة موظف</h2><p className="muted">الموظف يقبل الدعوة من حسابه قبل أن يحصل على صلاحيات الفرع.</p><form className="stack" onSubmit={inviteStaff}><label>رقم العضوية<input required value={memberNumber} onChange={e=>setMemberNumber(e.target.value)} placeholder="LY-000000001"/></label><label>رقم الموظف<input required value={employeeNumber} onChange={e=>setEmployeeNumber(e.target.value)} placeholder="EMP-001" pattern="[A-Za-z0-9-]{2,30}"/></label><label>الدور<select value={role} onChange={e=>setRole(e.target.value)}><option value="employee">موظف (عرض الفرع)</option><option value="scheduler">مسؤول الحجوزات</option><option value="manager">مدير الفرع</option></select></label><button className="btn" disabled={busy||!branch} type="submit">إرسال الدعوة <ArrowLeft size={15}/></button></form></aside></div>}
    </>}
  </main>;
}

export function CustomerBookings() {
  const [items,setItems]=useState<AppointmentBooking[]>([]);const [loading,setLoading]=useState(true);const [error,setError]=useState('');
  useEffect(()=>{void api.get<Page<AppointmentBooking>>('/api/v1/my/bookings').then(r=>setItems(r.data.data)).catch(e=>setError(errorText(e))).finally(()=>setLoading(false));},[]);
  return <main className="container content booking-page"><div className="section-head"><div><p className="eyebrow dark">رحلة ليلتي</p><h1>مواعيدي المؤكدة</h1><p className="muted">تُعرض الحجوزات التي أكدها مقدم الخدمة بعد قبول الطلب.</p></div><Link to="/requests" className="btn btn-quiet"><ArrowRight size={16}/>طلباتي</Link></div>{error&&<p className="alert" role="alert">{error}</p>}{loading?<div className="commerce-skeleton"/>:items.length===0?<div className="empty-state"><CalendarClock/><h3>لم تُحدد مواعيد بعد</h3><p>عند تأكيد موعد خدمة من المتجر، سيظهر هنا تلقائيًا.</p><Link to="/stores" className="btn">استكشف المتاجر</Link></div>:<div className="request-list">{items.map(b=><article className="request-card" key={b.id}><span className="request-number">موعد #{b.id}</span><h3>{b.resource?.name||'خدمة مناسبة'}</h3><p>{b.branch?.name||'الفرع'}</p><p><CalendarDays size={16}/> {riyadhDate(b.start_at)}</p><p><Clock3 size={16}/> {riyadhTime(b.start_at)} إلى {riyadhTime(b.end_at)}</p><div className="request-footer"><span className="soft-pill">{b.status==='confirmed'?'مؤكد':b.status==='completed'?'مكتمل':'ملغي'}</span><span className="muted">لا يشير إلى أي مدفوعات</span></div></article>)}</div>}</main>;
}
