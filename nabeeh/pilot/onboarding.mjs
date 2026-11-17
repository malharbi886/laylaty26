const fields = 'id,source,state,revision,file_name,note';
const maxAttachment = 1024 * 1024;

export class InvalidRequest extends Error {}

export async function readJson(req, limit = 1_400_000) {
  if (req.headers['content-type']?.split(';')[0] !== 'application/json') throw new InvalidRequest();
  const parts = [];
  let size = 0;
  for await (const part of req.iterator({destroyOnReturn: false})) {
    size += part.length;
    if (size > limit) throw new InvalidRequest();
    parts.push(part);
  }
  try {
    const data = JSON.parse(Buffer.concat(parts).toString('utf8'));
    if (data && typeof data === 'object' && !Array.isArray(data)) return data;
  } catch { /* Invalid JSON. */ }
  throw new InvalidRequest();
}

function documentExtension(bytes) {
  const signature = bytes.subarray(0, 8);
  if (signature.subarray(0, 5).toString('ascii') === '%PDF-') return 'pdf';
  if (signature.toString('hex') === '89504e470d0a1a0a') return 'png';
  if (signature.toString('hex').startsWith('ffd8ff')) return 'jpg';
  return null;
}

function documentFrom(body) {
  const name = body.fileName;
  if (typeof name !== 'string' || !name.trim() || name.length > 180 || /[\u0000-\u001f/\\]/u.test(name) ||
      typeof body.content !== 'string' || !/^[A-Za-z0-9+/]+={0,2}$/.test(body.content)) throw new InvalidRequest();
  const bytes = Buffer.from(body.content, 'base64');
  if (!bytes.length || bytes.length > maxAttachment || bytes.toString('base64') !== body.content) throw new InvalidRequest();
  if (!documentExtension(bytes)) throw new InvalidRequest();
  return [name, bytes];
}

export function createOnboarding({identity, stores, db, send}) {
  return async (req, res, match) => {
    const [, storeId, action, revision] = match;
    const store = stores.get(storeId);
    const principal = await identity.authenticate(req).catch(() => null);
    const staff = store && 'agent-' + store.actorId.slice('owner-'.length);
    const owner = store && principal?.actorId === store.actorId;
    const reviewer = store && principal?.actorId === staff;
    const staffOnly = action === 'review' || action === 'document';
    const permitted = staffOnly ? reviewer : owner || (req.method === 'GET' && reviewer);
    if (!store || principal?.tenantId !== store.tenantId || !permitted) {
      send(res, 403, {error: 'NOT_AUTHORIZED'});
      return;
    }
    try {
      if (action === 'document') {
        if (req.method !== 'GET') {
          send(res, 405, {error: 'METHOD_NOT_ALLOWED'});
          return;
        }
        const {rows} = await db.withinTenant(store.tenantId, tx => tx.query(
          "SELECT attachment FROM nabeeh_pilot_applications WHERE tenant_id=$1 AND revision=$2 AND state='pending'",
          [store.tenantId, Number(revision)],
        ));
        const bytes = rows[0]?.attachment;
        const extension = bytes && documentExtension(bytes);
        if (!extension) {
          send(res, 404, {error: 'DOCUMENT_UNAVAILABLE'});
          return;
        }
        send(res, 200, bytes, 'application/octet-stream', {
          'Content-Disposition': 'attachment; filename="nabeeh-document.' + extension + '"',
        });
        return;
      }
      if (req.method === 'GET' && !action) {
        const result = await db.withinTenant(store.tenantId, tx => tx.query(
          'SELECT ' + fields + ' FROM nabeeh_pilot_applications WHERE tenant_id=$1', [store.tenantId],
        ));
        send(res, 200, {application: result.rows[0] ?? null});
        return;
      }
      if (req.method !== 'POST') {
        send(res, 405, {error: 'METHOD_NOT_ALLOWED'});
        return;
      }
      const body = await readJson(req);
      if (action && (!Number.isSafeInteger(body.revision) || body.revision < 1)) throw new InvalidRequest();
      let sql, values;
      if (!action) {
        if (body.source !== 'laylaty' && body.source !== 'external') throw new InvalidRequest();
        const attachment = body.source === 'external' ? documentFrom(body) : [null, null];
        sql = 'INSERT INTO nabeeh_pilot_applications(tenant_id,source,file_name,attachment) ' +
          'VALUES($1,$2,$3,$4) ON CONFLICT (tenant_id) DO NOTHING';
        values = [store.tenantId, body.source, ...attachment];
      } else if (action === 'replace') {
        sql = "UPDATE nabeeh_pilot_applications SET file_name=$3,attachment=$4,state='pending',note=NULL,revision=revision+1 " +
          "WHERE tenant_id=$1 AND revision=$2 AND source='external' AND state='changes'";
        values = [store.tenantId, body.revision, ...documentFrom(body)];
      } else {
        const note = typeof body.note === 'string' ? body.note.trim() : '';
        if ((body.decision !== 'approved' && body.decision !== 'changes') || note.length > 500 ||
            note.includes('\0') || (body.decision === 'changes' && !note)) throw new InvalidRequest();
        sql = "UPDATE nabeeh_pilot_applications SET state=$3,note=$4,revision=revision+1 " +
          "WHERE tenant_id=$1 AND revision=$2 AND state='pending' AND ($3='approved' OR source='external')";
        values = [store.tenantId, body.revision, body.decision, body.decision === 'changes' ? note : null];
      }
      const result = await db.withinTenant(store.tenantId, tx => tx.query(sql + ' RETURNING ' + fields, values));
      send(res, result.rows[0] ? 200 : 409, {application: result.rows[0] ?? null});
    } catch (error) {
      send(res, error instanceof InvalidRequest ? 400 : 500, {error: 'APPLICATION_FAILED'});
    }
  };
}
