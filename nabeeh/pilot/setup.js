'use strict';

const el = id => document.getElementById(id);
const store = el('setup-store');
const policy = el('store-policy');
const faqs = el('faqs');
const question = el('setup-question');
const labels = {
  STORE_FAQ: 'المصدر: أسئلة المتجر الشائعة',
  STORE_POLICY: 'المصدر: سياسة المتجر',
  CATALOG_SNAPSHOT: 'المصدر: كتالوج المتجر',
  AMBIGUOUS: 'يحتاج إلى توضيح: أكثر من منتج مطابق',
  REQUIRES_STAFF: 'تحويل مقترح: يحتاج إلى موظف',
  NO_MATCH: 'تحويل مقترح: لا توجد معلومات مطابقة',
  UNVERIFIED_SNAPSHOT: 'تحويل مقترح: بيانات المنتج غير موثّقة أو قديمة',
  CATALOG_UNAVAILABLE: 'الكتالوج غير متصل',
};
let setup;
let busy = false;

async function request(path, method, token, body) {
  const response = await fetch(path, {
    method,
    headers: {
      'X-Nabeeh-Pilot':'1',
      ...(token && {Authorization:'Bearer ' + token}),
      ...(body && {'Content-Type':'application/json'}),
    },
    ...(body && {body:JSON.stringify(body)}),
  });
  if (!response.ok) throw new Error(String(response.status));
  return response.json();
}

function renderProgress() {
  el('setup-progress').hidden = !setup;
  el('setup-tools').hidden = !setup;
  el('approval-step').textContent = setup ? 'مكتمل' : '';
  el('knowledge-step').textContent = setup?.policy || setup?.faqs.length ? 'مكتمل' : 'بانتظار الإدخال';
  el('preview-step').textContent = setup?.tested ? 'مكتمل' : 'بانتظار التجربة';
}

function setBusy(value) {
  busy = value;
  store.disabled = value;
  for (const control of el('setup-tools').querySelectorAll('input,textarea,button')) control.disabled = value;
  el('add-faq').disabled = value || faqs.children.length >= 12;
}

function addFaq(entry = {question:'',answer:''}) {
  if (faqs.children.length >= 12) return;
  const row = document.createElement('fieldset');
  const title = document.createElement('legend');
  title.textContent = 'سؤال شائع';
  row.append(title);
  for (const [key, labelText, limit] of [['question','السؤال الشائع',250],['answer','الجواب المعتمد',1000]]) {
    const label = document.createElement('label');
    label.textContent = labelText;
    const field = document.createElement(key === 'question' ? 'input' : 'textarea');
    field.name = key;
    field.value = entry[key];
    field.required = true;
    field.maxLength = limit;
    label.append(field);
    row.append(label);
  }
  const remove = document.createElement('button');
  remove.type = 'button';
  remove.className = 'secondary';
  remove.textContent = 'حذف السؤال';
  remove.addEventListener('click', () => {
    row.remove();
    el('add-faq').disabled = false;
    el('add-faq').focus();
  });
  row.append(remove);
  faqs.append(row);
  el('add-faq').disabled = faqs.children.length >= 12;
}

function fillKnowledge() {
  policy.value = setup.policy;
  faqs.replaceChildren();
  setup.faqs.forEach(addFaq);
}

async function run(action, body) {
  if (busy) return;
  const storeId = store.value;
  const path = '/pilot/setup/' + storeId;
  const status = el({load:'setup-status',save:'knowledge-status',simulate:'simulation-status'}[action]);
  status.textContent = 'جارٍ تحديث البيانات…';
  setBusy(true);
  try {
    const {token} = await request('/pilot/session/' + storeId, 'POST');
    if (action === 'simulate') {
      const {result} = await request(path + '/simulate', 'POST', token, body);
      el('simulation-output').hidden = false;
      el('simulation-source').textContent = labels[result.reason] +
        (result.version ? '، الإصدار ' + result.version : '');
      el('simulation-reply').textContent = result.reply;
      const {setup: latest} = await request(path, 'GET', token);
      if (latest.revision === setup.revision) setup = latest;
      status.textContent = 'اكتمل الاختبار.';
    } else {
      ({setup} = await request(path, action === 'load' ? 'GET' : 'POST', token, body));
      fillKnowledge();
      el('simulation-output').hidden = true;
      status.textContent = action === 'save' ? 'حُفظت معرفة المتجر.' : 'طلب التسجيل مقبول.';
    }
  } catch (error) {
    status.textContent = error.message === '403' ? 'يتاح الإعداد بعد قبول طلب المتجر.' :
      error.message === '409' ? 'حُفظ إصدار أحدث في نافذة أخرى. أعد تحميل الصفحة قبل الحفظ.' :
      error.message === '400' ? 'تحقّق من الحقول ومن عدم تكرار الأسئلة.' : 'تعذّر إكمال الطلب.';
  } finally {
    renderProgress();
    setBusy(false);
  }
}

store.addEventListener('change', () => {
  setup = undefined;
  policy.value = '';
  faqs.replaceChildren();
  question.value = '';
  el('knowledge-status').textContent = '';
  el('simulation-status').textContent = '';
  el('simulation-output').hidden = true;
  renderProgress();
  run('load');
});
el('add-faq').addEventListener('click', () => {
  addFaq();
  faqs.lastElementChild.querySelector('input').focus();
});
el('knowledge').addEventListener('submit', event => {
  event.preventDefault();
  run('save', {revision:setup.revision, policy:policy.value, faqs:[...faqs.children].map(row => ({
    question:row.querySelector('input').value,
    answer:row.querySelector('textarea').value,
  }))});
});
el('simulation').addEventListener('submit', event => {
  event.preventDefault();
  run('simulate', {question:question.value});
});
for (const button of document.querySelectorAll('[data-question]')) {
  button.addEventListener('click', () => {
    question.value = button.dataset.question;
    run('simulate', {question:question.value});
  });
}
const selected = new URLSearchParams(location.search).get('store');
if ([...store.options].some(option => option.value === selected)) store.value = selected;
run('load');
