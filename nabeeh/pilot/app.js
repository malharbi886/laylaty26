'use strict';

const byId = id => document.getElementById(id);
const store = byId('store');
const consent = byId('consent');
const connect = byId('connect');
const disconnect = byId('disconnect');
const refresh = byId('refresh');
const sku = byId('sku');
const answer = byId('answer');
const answerSource = byId('answer-source');
const statuses = {
  CONNECTED: 'متصل',
  NOT_CONNECTED: 'غير متصل',
  REVOKED: 'أُلغي الربط. يتطلب الربط مجددًا تفويضًا جديدًا.',
};
let connection = null;
let busy = false;

function render() {
  const canConnect = connection?.state === 'NOT_CONNECTED';
  byId('state').textContent = busy ? 'جارٍ تحديث حالة الربط…'
    : statuses[connection?.state] ?? 'تعذّر تحديد حالة الربط';
  byId('reference').hidden = !connection?.connectionId;
  byId('connection-id').textContent = connection?.connectionId ?? '';
  byId('consent-label').hidden = !canConnect;
  connect.hidden = !canConnect;
  connect.disabled = busy || !consent.checked;
  disconnect.hidden = connection?.state !== 'CONNECTED';
  disconnect.disabled = busy;
  refresh.disabled = busy;
  store.disabled = busy;
  consent.disabled = busy;
  byId('ask').disabled = busy || connection?.state !== 'CONNECTED';
  sku.disabled = busy;
}

async function request(path, method, token, body) {
  const response = await fetch(path, {
    method,
    cache: 'no-store',
    headers: {
      'X-Nabeeh-Pilot': '1',
      ...(token ? { Authorization: 'Bearer ' + token } : {}),
      ...(body ? { 'Content-Type': 'application/json' } : {}),
    },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });
  if (!response.ok) throw new Error(String(response.status));
  return response.json();
}

async function update(action) {
  if (busy) return;
  busy = true;
  const id = store.value;
  const path = '/v1/laylaty/connections';
  byId('feedback').textContent = '';
  answer.textContent = '';
  answerSource.hidden = true;
  render();
  try {
    const { token } = await request('/pilot/session/' + id, 'POST');
    if (action === 'connect') {
      const { installationProof } = await request('/pilot/proof/' + id, 'POST', token);
      connection = await request(path, 'POST', token, { externalStoreId: id, installationProof });
    } else if (action === 'disconnect') {
      connection = await request(path + '/' + id, 'DELETE', token);
    } else {
      connection = await request(path + '/' + id, 'GET', token);
    }
    consent.checked = false;
  } catch (error) {
    connection = null;
    byId('feedback').textContent = error.message === '409'
      ? 'يتطلب الربط مجددًا تفويضًا جديدًا.'
      : 'تعذّر إكمال الطلب. حدّث الحالة قبل المحاولة مرة أخرى.';
  } finally {
    busy = false;
    render();
  }
}

store.addEventListener('change', () => {
  connection = null;
  consent.checked = false;
  update('status');
});
consent.addEventListener('change', render);
connect.addEventListener('click', () => {
  if (consent.checked && connection?.state === 'NOT_CONNECTED') update('connect');
});
disconnect.addEventListener('click', () => update('disconnect'));
refresh.addEventListener('click', () => update('status'));
byId('product-form').addEventListener('submit', async event => {
  event.preventDefault();
  if (busy || connection?.state !== 'CONNECTED') return;
  const id = store.value;
  const productId = sku.value;
  busy = true;
  answer.textContent = 'جارٍ التحقق من بيانات المنتج…';
  answerSource.hidden = true;
  render();
  try {
    const { token } = await request('/pilot/session/' + id, 'POST');
    const result = await request('/v1/laylaty/connections/' + id + '/products/' + encodeURIComponent(productId), 'GET', token);
    answer.textContent = result.text;
    if (result.source === 'NABEEH_CATALOG_SNAPSHOT') {
      answerSource.textContent = 'المصدر: كتالوج نبيه التجريبي، الإصدار ' + result.sourceVersion;
      answerSource.hidden = false;
    }
  } catch (error) {
    if (error.message === '403') connection = null;
    answer.textContent = 'تعذّر قراءة المنتج. حدّث حالة الربط قبل إعادة المحاولة.';
  } finally {
    busy = false;
    render();
  }
});
update('status');
