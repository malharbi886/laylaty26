import { InvalidRequest, readJson } from './onboarding.mjs';

const empty = Object.freeze({revision:0, policy:'', faqs:[], tested:false});
const fields = 'revision,policy,faqs,tested';

function clean(value, limit) {
  if (typeof value !== 'string' || [...value].length > limit || value.includes('\0')) throw new InvalidRequest();
  return value.trim();
}

function normalize(value) {
  return value.toLowerCase().replace(/[\u064b-\u065f\u0670ـ]/g, '')
    .replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
    .replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
}

function knowledgeReply(setup, question) {
  const key = normalize(question);
  // Price, stock, transactional and complaint questions remain under catalog/handoff rules.
  if (/(?:^| )(?:ال)?(?:سعر|اسعار|بكم|مخزون|كميه|توفر|متوفر|متوفره|موجود|متاح|حجز|دفع|استرجاع|ارجاع|شكوي|فاتوره|طلب|الغاء|شراء|موعد)(?: |$)/u.test(key)) return null;
  const faq = setup.faqs.find(entry => normalize(entry.question) === key);
  if (faq) return {outcome:'ANSWERED', reply:faq.answer, reason:'STORE_FAQ', version:setup.revision};
  if (setup.policy && /^(?:ما هي |ما )?سياسه المتجر$/u.test(key)) {
    return {outcome:'ANSWERED', reply:setup.policy, reason:'STORE_POLICY', version:setup.revision};
  }
  return null;
}

export function createMerchantSetup({identity, stores, db, connections, send}) {
  return async (req, res, [, storeId, action]) => {
    const store = stores.get(storeId);
    const principal = await identity.authenticate(req).catch(() => null);
    if (!store || principal?.tenantId !== store.tenantId || principal?.actorId !== store.actorId) {
      send(res, 403, {error:'NOT_AUTHORIZED'});
      return;
    }
    if (!(req.method === 'POST' || (req.method === 'GET' && !action))) {
      send(res, 405, {error:'METHOD_NOT_ALLOWED'});
      return;
    }
    const tenant = store.tenantId;
    try {
      const state = await db.withinTenant(tenant, async tx => {
        const {rows} = await tx.query(
          "SELECT s.revision,s.policy,s.faqs,s.tested FROM nabeeh_pilot_applications a " +
          "LEFT JOIN nabeeh_pilot_setup s USING(tenant_id) WHERE a.tenant_id=$1 AND a.state='approved'",
          [tenant],
        );
        if (!rows.length) return null;
        return rows[0].revision === null ? empty : rows[0];
      });
      if (!state) {
        send(res, 403, {error:'APPROVAL_REQUIRED'});
        return;
      }
      if (req.method === 'GET') {
        send(res, 200, {setup:state});
        return;
      }
      const body = await readJson(req, 64_000);
      if (action === 'simulate') {
        const question = clean(body.question, 500);
        if (!question) throw new InvalidRequest();
        const result = knowledgeReply(state, question) ??
          await connections.previewCatalog({...principal, externalStoreId:storeId}, question);
        if (state.revision > 0) {
          await db.withinTenant(tenant, tx => tx.query(
            "UPDATE nabeeh_pilot_setup SET tested=true WHERE tenant_id=$1 AND revision=$2",
            [tenant,state.revision],
          ));
        }
        send(res, 200, {result});
        return;
      }
      if (!Number.isSafeInteger(body.revision) || body.revision < 0 ||
          !Array.isArray(body.faqs) || body.faqs.length > 12) throw new InvalidRequest();
      const policy = clean(body.policy, 1500);
      const faqs = body.faqs.map(entry => {
        const question = clean(entry?.question, 250);
        const answer = clean(entry?.answer, 1000);
        if (!normalize(question) || !answer) throw new InvalidRequest();
        return {question,answer};
      });
      if (new Set(faqs.map(entry => normalize(entry.question))).size !== faqs.length) throw new InvalidRequest();
      const values = [tenant,policy,JSON.stringify(faqs)];
      const {rows} = await db.withinTenant(tenant, tx => body.revision === 0
        ? tx.query("INSERT INTO nabeeh_pilot_setup(tenant_id,policy,faqs) VALUES($1,$2,$3) " +
            "ON CONFLICT (tenant_id) DO NOTHING RETURNING " + fields, values)
        : tx.query("UPDATE nabeeh_pilot_setup SET policy=$2,faqs=$3,revision=revision+1,tested=false " +
            "WHERE tenant_id=$1 AND revision=$4 RETURNING " + fields, [...values,body.revision]));
      send(res, rows.length ? 200 : 409, {setup:rows[0] ?? null});
    } catch (error) {
      send(res, error instanceof InvalidRequest ? 400 : 500, {error:'SETUP_FAILED'});
    }
  };
}
