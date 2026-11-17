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
let pendingTurn;
const question = byId('question');
const connectionPath = id => '/v1/laylaty/connections/' + id;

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
  byId('sync-product').disabled = byId('ask').disabled;
  sku.disabled = busy;
  question.disabled = busy || connection?.state !== 'CONNECTED';
  byId('send-question').disabled = question.disabled;
  byId('load-inbox').disabled = busy;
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
  byId('sync-status').textContent = '';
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
    try {
      const history = await request(connectionPath(id) + '/conversation', 'GET', token);
      showTurns('conversation', history.turns);
    } catch {
      byId('conversation-status').textContent = 'تعذّر تحميل سجل المحادثة.';
    }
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
  pendingTurn = undefined;
  question.value = '';
  for (const id of ['conversation', 'inbox']) {
    byId(id).replaceChildren();
    byId(id + '-status').textContent = '';
  }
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
function turnElement(turn, inbox = false) {
  const item = document.createElement('li');
  item.dataset.turnId = turn.id;
  for (const text of [turn.question, turn.reply]) {
    const p = document.createElement('p');
    p.textContent = text;
    item.append(p);
  }
  if (turn.outcome === 'HUMAN_HANDOFF' || turn.source_version) {
    const detail = document.createElement('p');
    detail.textContent = turn.outcome === 'HUMAN_HANDOFF'
      ? 'رقم المتابعة ' : 'المصدر: كتالوج نبيه التجريبي، الإصدار ';
    const value = document.createElement('bdi');
    value.textContent = turn.outcome === 'HUMAN_HANDOFF' ? turn.id : turn.source_version;
    detail.append(value);
    item.append(detail);
  }
  if (turn.staff_reply) {
    const reply = document.createElement('p');
    reply.textContent = 'رد فريق المتجر: ' + turn.staff_reply;
    item.append(reply);
  }
  if (turn.outcome === 'HUMAN_HANDOFF') {
    const state = document.createElement('p');
    state.textContent = turn.closed_at ? 'حالة المتابعة: مغلق' : 'حالة المتابعة: مفتوح';
    item.append(state);
  }
  if (inbox && !turn.closed_at) {
    const form = document.createElement('form');
    const label = document.createElement('label');
    label.textContent = 'رد الموظف';
    const message = document.createElement('textarea');
    message.required = true;
    message.maxLength = 1000;
    label.append(message);
    const submit = document.createElement('button');
    submit.textContent = 'حفظ الرد وإغلاق الطلب';
    form.append(label, submit);
    form.addEventListener('submit', event => {
      event.preventDefault();
      closeFollowUp(turn, item, message.value.trim());
    });
    item.append(form);
  }
  return item;
}

function showTurns(id, turns) {
  byId(id).replaceChildren(...turns.map(turn => turnElement(turn, id === 'inbox')));
  byId(id + '-status').textContent = turns.length ? '' :
    id === 'inbox' ? 'لا توجد طلبات متابعة لهذا المتجر.' : 'لا توجد رسائل لهذا المتجر بعد.';
}

async function runConversation(inbox) {
  if (busy || (!inbox && connection?.state !== 'CONNECTED')) return;
  const id = store.value;
  const draft = question.value.trim();
  if (!inbox && !draft) return;
  if (!inbox && pendingTurn?.question !== draft) {
    pendingTurn = {requestId: crypto.randomUUID(), question: draft};
  }
  const status = byId(inbox ? 'inbox-status' : 'conversation-status');
  busy = true;
  status.textContent = 'جارٍ التحميل…';
  render();
  try {
    const {token} = await request('/pilot/' + (inbox ? 'staff/' : 'session/') + id, 'POST');
    if (inbox) {
      const result = await request(connectionPath(id) + '/inbox', 'GET', token);
      showTurns('inbox', result.turns);
    } else {
      const turn = await request(connectionPath(id) + '/conversation', 'POST', token, pendingTurn);
      const history = byId('conversation');
      if (![...history.children].some(item => item.dataset.turnId === turn.id)) {
        history.prepend(turnElement(turn));
      }
      pendingTurn = undefined;
      question.value = '';
      status.textContent = 'وصل رد نبيه.';
    }
  } catch {
    status.textContent = 'تعذّر إكمال الطلب. يمكنك إعادة المحاولة.';
  } finally {
    busy = false;
    render();
  }
}

async function closeFollowUp(turn, item, message) {
  if (busy || !message) return;
  const id = store.value;
  const status = byId('inbox-status');
  busy = true;
  item.querySelector('button').disabled = true;
  status.textContent = 'جارٍ حفظ الرد…';
  render();
  try {
    const {token} = await request('/pilot/staff/' + id, 'POST');
    const closed = await request(connectionPath(id) + '/inbox/' + turn.id + '/close', 'POST', token, {message});
    const updated = {...turn, ...closed};
    item.replaceWith(turnElement(updated, true));
    const historyItem = [...byId('conversation').children].find(entry => entry.dataset.turnId === turn.id);
    historyItem?.replaceWith(turnElement(updated));
    status.textContent = 'حُفظ الرد وأُغلق الطلب.';
  } catch (error) {
    item.querySelector('button').disabled = false;
    status.textContent = error.message === '409'
      ? 'أُغلق هذا الطلب بالفعل. حدّث صندوق المتابعة لعرض الرد.'
      : 'تعذّر حفظ الرد. أعد المحاولة.';
  } finally {
    busy = false;
    render();
  }
}

byId('conversation-form').addEventListener('submit', event => {
  event.preventDefault();
  runConversation(false);
});
byId('load-inbox').addEventListener('click', () => runConversation(true));
byId('sync-product').addEventListener('click', async () => {
  if (busy || connection?.state !== 'CONNECTED') return;
  const id = store.value;
  const status = byId('sync-status');
  busy = true;
  status.textContent = 'جارٍ جلب تحديث الكتالوج…';
  render();
  try {
    const {token} = await request('/pilot/session/' + id, 'POST');
    const result = await request(connectionPath(id) + '/products/featured-01/sync', 'POST', token);
    status.textContent = result.updated ? 'حُفظ تحديث المنتج التجريبي.' : 'لا يوجد إصدار أحدث.';
    answer.textContent = '';
    answerSource.hidden = true;
  } catch {
    status.textContent = 'تعذّرت المزامنة. حدّث حالة الربط وأعد المحاولة.';
  } finally {
    busy = false;
    render();
  }
});
update('status');
