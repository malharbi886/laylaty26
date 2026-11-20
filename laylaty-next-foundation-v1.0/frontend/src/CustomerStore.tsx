import { useEffect, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, errorText, type Page, type Store } from './api';

type Item = { id: number; name: string; type: string; price: string | null; description: string | null };
type PublicStore = Pick<Store, 'id' | 'name' | 'slug' | 'description' | 'activity'>;

export default function CustomerStore({ signedIn }: { signedIn: boolean }) {
  const { id } = useParams();
  const [store, setStore] = useState<PublicStore | null>(null);
  const [items, setItems] = useState<Item[]>([]);
  const [selected, setSelected] = useState('');
  const [quantity, setQuantity] = useState(1);
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [notes, setNotes] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    setStore(null); setError(''); setItems([]);
    void Promise.all([
      api.get<PublicStore>(`/api/v1/stores/${id}`),
      api.get<Page<Item>>(`/api/v1/stores/${id}/items`),
    ]).then(([s, i]) => { setStore(s.data); setItems(i.data.data); })
      .catch(err => setError(errorText(err)));
  }, [id]);

  async function request(e: FormEvent) {
    e.preventDefault();
    setBusy(true); setError(''); setMessage('');
    try {
      if (store?.activity?.kind === 'hall') {
        await api.post(`/api/v1/stores/${id}/bookings`, {
          starts_at: start, ends_at: end, notes: notes || null,
        });
        setMessage('تم إرسال طلب الحجز. لا يصبح الموعد مؤكدًا حتى يعتمد التاجر الطلب.');
      } else {
        await api.post(`/api/v1/stores/${id}/orders`, {
          lines: [{ item_id: Number(selected), quantity }], notes: notes || null,
        });
        setMessage('تم إرسال الطلب للتاجر. لا تُحصّل ليلتي أي مبالغ من العميل.');
      }
      setNotes('');
    } catch (err) { setError(errorText(err)); }
    finally { setBusy(false); }
  }

  const isHall = store?.activity?.kind === 'hall';
  return <main className="container content slim" dir="rtl">
    <Link to="/stores" className="text-button">العودة للمتاجر</Link>
    {store && <><h1>{store.name}</h1><p className="muted">{store.activity?.name_ar}</p><p>{store.description}</p></>}
    {error && <p role="alert" className="alert">{error}</p>}
    {message && <p role="status" className="success-note">{message}</p>}
    {!store && !error && <p>جارٍ تحميل المتجر...</p>}
    {store && <section className="panel">
      <h2>{isHall ? 'طلب حجز القاعة' : 'المنتجات والخدمات المتاحة'}</h2>
      {!isHall && items.map(item => <div key={item.id} className="item-line">
        <div><strong>{item.name}</strong><small>{item.description}</small></div>
        <span>{item.price === null ? 'السعر بالاتفاق' : `${item.price} ر.س`}</span>
      </div>)}
      {!signedIn ? <p>لإرسال الطلب، <Link className="text-button" to="/login">سجّل الدخول أولًا</Link>.</p> :
      <form className="stack" onSubmit={e => void request(e)}>
        {isHall ? <>
          <label>بداية الحجز<input type="datetime-local" required value={start} onChange={e => setStart(e.target.value)}/></label>
          <label>نهاية الحجز<input type="datetime-local" required value={end} onChange={e => setEnd(e.target.value)}/></label>
        </> : <>
          <label>المنتج أو الخدمة
            <select required value={selected} onChange={e => setSelected(e.target.value)}>
              <option value="">اختر من القائمة</option>
              {items.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
          </label>
          <label>الكمية<input type="number" required min="1" max="1000" value={quantity} onChange={e => setQuantity(Number(e.target.value))}/></label>
        </>}
        <label>ملاحظات للتاجر<input maxLength={3000} value={notes} onChange={e => setNotes(e.target.value)}/></label>
        <button className="btn" type="submit" disabled={busy || (!isHall && !items.length)}>
          {busy ? 'جارٍ الإرسال...' : isHall ? 'إرسال طلب الحجز' : 'إرسال الطلب'}
        </button>
        <small>الدفع والترتيبات المالية مباشرة مع التاجر. الطلب لا يمثل فاتورة مدفوعة.</small>
      </form>}
    </section>}
  </main>;
}
