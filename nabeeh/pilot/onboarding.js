'use strict';
const element = id => document.getElementById(id);
const merchant = element('merchant');
const source = element('source');
const documentInput = element('document');
const note = element('note');
let application;
let busy = false;

function render() {
  const editing = application?.state === 'changes';
  const hasAccess = application !== undefined;
  const needsDocument = editing || source.value === 'external';
  element('application-form').hidden = !hasAccess || (Boolean(application) && !editing);
  element('choose-source').hidden = editing;
  element('documents').hidden = !needsDocument;
  documentInput.required = needsDocument;
  element('submit-application').disabled = busy || (needsDocument && !documentInput.files.length);
  element('submit-application').textContent = editing ? 'إعادة إرسال الطلب' : 'إرسال الطلب';
  element('reference').hidden = !application;
  element('open-setup').hidden = application?.state !== 'approved';
  element('open-setup').href = '/setup?store=' + encodeURIComponent(merchant.value);
  element('application-id').textContent = application?.id ?? '';
  element('review-note').hidden = !application?.note;
  element('review-note').textContent = application?.note ?? '';
  element('current-file').hidden = !application?.file_name;
  element('current-file').textContent = application?.file_name ? 'المرفق: ' + application.file_name : '';
  element('review').hidden = application?.state !== 'pending';
  element('request-changes').hidden = application?.source !== 'external';
  element('download-document').hidden = !application?.file_name;
  element('changes').disabled = busy || !note.value.trim();
  for (const control of [merchant,source,documentInput,note,element('approve'),element('download-document'),element('refresh-application')]) control.disabled = busy;
  const states = {pending:'قيد المراجعة',changes:'يحتاج تعديلًا',approved:'تم قبول الطلب'};
  element('application-status').textContent = busy ? 'جارٍ تحديث الطلب…' :
    states[application?.state] ?? (hasAccess ? 'لم يُرسل طلب لهذا المتجر.' : 'حالة الطلب غير متاحة.');
}

async function request(path, method, token, body, download = false) {
  const res = await fetch(path, {
    method,
    headers: {
      'X-Nabeeh-Pilot': '1',
      ...(token && {Authorization: 'Bearer ' + token}),
      ...(body && {'Content-Type':'application/json'}),
    },
    ...(body && {body:JSON.stringify(body)}),
  });
  if (!res.ok) throw new Error(String(res.status));
  return download ? res : res.json();
}

async function run(action = 'load', decision) {
  if (busy) return;
  const id = merchant.value;
  const path = '/pilot/applications/' + id;
  busy = true;
  element('result').textContent = '';
  render();
  try {
    const identity = action === 'review' || action === 'download' ? '/pilot/staff/' : '/pilot/session/';
    const {token} = await request(identity + id, 'POST');
    let result;
    if (action === 'download') {
      const response = await request(path + '/document/' + application.revision, 'GET', token, undefined, true);
      const attachment = await response.blob();
      const link = document.createElement('a');
      const attachmentUrl = URL.createObjectURL(attachment);
      link.href = attachmentUrl;
      link.download = /filename="(nabeeh-document\.(?:pdf|png|jpg))"/.exec(response.headers.get('Content-Disposition'))?.[1]
        ?? 'nabeeh-document';
      document.body.append(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(attachmentUrl), 1000);
      return;
    }
    if (action === 'load') {
      result = await request(path, 'GET', token);
    } else if (action === 'review') {
      result = await request(path + '/review', 'POST', token, {decision,note:note.value,revision:application.revision});
    } else {
      const payload = application ? {revision:application.revision} : {source:source.value};
      if (application || source.value === 'external') {
        const file = documentInput.files[0];
        if (!file || file.size > 1048576) throw new Error('400');
        payload.fileName = file.name;
        const bytes = new Uint8Array(await file.arrayBuffer());
        const chunks = [];
        for (let offset = 0; offset < bytes.length; offset += 8192) {
          chunks.push(String.fromCharCode(...bytes.subarray(offset, offset + 8192)));
        }
        payload.content = btoa(chunks.join(''));
      }
      result = await request(path + (application ? '/replace' : ''), 'POST', token, payload);
    }
    application = result.application;
    documentInput.value = '';
    note.value = '';
  } catch (error) {
    element('result').textContent = ['404','409'].includes(error.message) ? 'تغيّرت حالة الطلب. حدّثها ثم أعد المحاولة.' :
      error.message === '400' ? 'تحقّق من بيانات الطلب والمرفق ثم أعد المحاولة.' : 'تعذّر تحديث الطلب.';
  } finally {
    busy = false;
    render();
  }
}

merchant.addEventListener('change', () => {
  application = undefined;
  source.value = 'laylaty';
  documentInput.value = '';
  note.value = '';
  run();
});
source.addEventListener('change', render);
documentInput.addEventListener('change', render);
note.addEventListener('input', render);
element('application-form').addEventListener('submit', event => {
  event.preventDefault();
  run('submit');
});
element('refresh-application').addEventListener('click', () => run());
element('download-document').addEventListener('click', () => run('download'));
element('changes').addEventListener('click', () => run('review', 'changes'));
element('approve').addEventListener('click', () => run('review', 'approved'));
run();
