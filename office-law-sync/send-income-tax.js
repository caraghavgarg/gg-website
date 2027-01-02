/* Reads the Income-tax Acts and Rules (public law only) from the Income Tax Department's site and sends
   them to ggassociates.in. Reads nothing from the office portal or any client file.
     node send-income-tax.js            send now
     node send-income-tax.js --if-due   send only if today's 2:50 PM run is pending, or Sync now was pressed */
'use strict';
const fs = require('fs'), path = require('path'), zlib = require('zlib');
const { execFile } = require('child_process');

const SITE = (process.env.LAWSYNC_SITE || 'https://ggassociates.in').replace(/\/+$/, '');
const ITD = (process.env.LAWSYNC_ITD || 'https://www.incometaxindia.gov.in').replace(/\/+$/, '');
const BOOKS = [
  { id: 'income-tax-act-2025', name: 'Income-tax Act, 2025', cat: 8325573, rules: 16666527 },
  { id: 'income-tax-act-1961', name: 'Income-tax Act, 1961', cat: 4209131, rules: 6388690 },
];
const here = f => path.join(__dirname, f);
const read = (f, d) => { try { return fs.readFileSync(here(f), 'utf8').trim(); } catch (e) { return d; } };
const say = t => { const line = new Date().toLocaleString('en-IN') + '  ' + t; console.log(line); try { fs.appendFileSync(here('log.txt'), line + '\n'); } catch (e) { } };
/* The key is kept in the Windows user's own profile, not in this folder. A key.txt found here is moved there. */
function readKey() {
  if (process.env.LAWSYNC_KEY) return process.env.LAWSYNC_KEY;
  if (!process.env.APPDATA) return read('key.txt', '');
  const dir = path.join(process.env.APPDATA, 'GG-Law-Sync'), kept = path.join(dir, 'key.txt');
  const old = read('key.txt', '');
  if (old) {
    try {
      fs.mkdirSync(dir, { recursive: true });
      fs.writeFileSync(kept, old);
      if (fs.readFileSync(kept, 'utf8') === old) { fs.rmSync(here('key.txt')); say('Key moved to your Windows profile.'); }
    } catch (e) { say('Could not move the key: ' + why(e)); }
    return old;
  }
  try { return fs.readFileSync(kept, 'utf8').trim(); } catch (e) { return ''; }
}
const sleep = ms => new Promise(r => setTimeout(r, ms));
const why = e => e.message + (e.cause ? ' (' + (e.cause.code || e.cause.message) + ')' : '');

/* some government sites leave out a middle certificate; curl.exe (part of Windows) still checks it fully */
function curlGet(url) {
  return new Promise((ok, no) => execFile(process.platform === 'win32' ? 'curl.exe' : 'curl', ['-sS', '--max-time', '180', '--proto', '=http,https', '-H', 'accept: application/json', '-w', '\n%{http_code}', '--url', url], { maxBuffer: 200 * 1024 * 1024, windowsHide: true }, (e, out, errOut) => {
    if (e) return no(new Error('curl: ' + (String(errOut || '').trim() || e.message).slice(0, 200)));
    const i = out.lastIndexOf('\n');
    ok({ status: +out.slice(i + 1), text: out.slice(0, i) });
  }));
}
async function json(url) {
  for (let i = 0; ; i++) {
    try {
      let r;
      try { const x = await fetch(url, { signal: AbortSignal.timeout(90000), headers: { accept: 'application/json' } }); r = { status: x.status, text: await x.text() }; }
      catch (e) { if (!/UNABLE_TO_VERIFY_LEAF_SIGNATURE|UNABLE_TO_GET_ISSUER_CERT/.test(why(e))) throw new Error(why(e)); r = await curlGet(url); }
      if (r.status < 200 || r.status >= 300) throw new Error('Income Tax site answered ' + r.status);
      return JSON.parse(r.text);
    } catch (e) { if (i >= 2) throw e; await sleep(1500 * (i + 1)); }
  }
}

async function site(key, body) {
  const o = { headers: { 'x-gg-key': key, accept: 'application/json', 'user-agent': 'GG-Office-Law-Sync/1.0' }, signal: AbortSignal.timeout(180000) };
  if (body) Object.assign(o, { method: 'POST', body: JSON.stringify({ data: zlib.gzipSync(JSON.stringify(body)).toString('base64') }), headers: Object.assign(o.headers, { 'content-type': 'application/json' }) });
  const r = await fetch(SITE + '/?rest_route=/gg/v1/law' + (body ? '' : '&t=' + Date.now()), o);
  const text = await r.text(); let j = null; try { j = JSON.parse(text); } catch (e) { }
  if (!r.ok || !j) throw new Error('website answered ' + r.status + (j && j.message ? ': ' + j.message : ''));
  return j;
}

const list = (filter, size, page, fields) => json(`${ITD}/o/headless-delivery/v1.0/sites/20117/structured-contents?flatten=true&fields=${fields}&pageSize=${size}&page=${page}&filter=${encodeURIComponent(filter)}`);
const cat = c => `taxonomyCategoryIds/any(x:x eq ${c})`;
const val = (item, name) => { const f = (item.contentFields || []).find(x => x.name === name); return (f && f.contentFieldValue && f.contentFieldValue.data) || ''; };
const num = s => String(s).replace(/\s+/g, ' ').trim().slice(0, 80);

/* the Act is kept once for each Finance Act year: the newest year that has sections */
async function sectionFilter(b) {
  const years = (await json(ITD + '/o/c/yearassetcategories/?pageSize=-1&sort=year:desc')).items || [];
  for (const y of years.slice(0, 5)) {
    const filter = `${cat(b.cat)} and ${cat(y.assetCategoryID)} and contentStructureId eq 35412`;
    if ((await list(filter, 1, 1, 'id')).totalCount > 100) return { filter, year: String(y.year) };
  }
  throw new Error('no sections found on the Income Tax site');
}

async function readAll(filter, kind, used) {
  const out = [], sec = kind === 'sec';
  for (let page = 1; page <= 60; page++) {
    const j = await list(filter, 200, page, 'id,title,contentFields');
    if (!Array.isArray(j.items)) throw new Error('the Income Tax site sent an unexpected answer');
    for (const i of j.items) {
      let no = num(val(i, sec ? 'sectionNumber' : 'ruleNumber'));
      if (!no && !sec) no = num(String(i.title || '').replace(/^rule\s*-?\s*/i, ''));
      if (!no) continue;
      const base = (sec ? 's' : 'r') + (no.replace(/^(section|rule)\s+/i, '').replace(/[^A-Za-z0-9]/g, '').toLowerCase() || 'x');
      let key = base; for (let n = 2; used.has(key); n++) key = base + '-' + n;
      used.add(key);
      const m = /^(\d+)([A-Za-z]*)/.exec(no), s = m ? m[2].toUpperCase() : '';
      const foot = val(i, 'footnotes');
      out.push({
        key, num: no,
        name: String(val(i, sec ? 'sectionShortDescription' : 'ruleShortDescription')).slice(0, 400),
        chapter: String(val(i, sec ? 'chapterTitle' : 'subjectTitle')).slice(0, 250),
        ord: m ? +m[1] * 1000 + (s ? Math.min(999, 26 * (s.length - 1) + s.charCodeAt(s.length - 1) - 64) : 0) : 999999999,
        html: val(i, 'documentContent') + (foot ? '<hr>' + foot : ''),
      });
    }
    if (page * 200 >= j.totalCount) break;
  }
  return out;
}

/* notifications and circulars: everything the first time, later only the last three years */
async function readDocs(all) {
  const years = (await json(ITD + '/o/c/yearassetcategories/?pageSize=-1&sort=year:desc')).items || [];
  const from = all ? 0 : new Date().getFullYear() - 2, out = new Map();
  for (const [structure, type] of [[36057, 'notification'], [36050, 'circular']]) {
    for (const y of years.filter(y => parseInt(y.year, 10) >= from)) {
      for (let page = 1; page <= 60; page++) {
        const j = await list(`contentStructureId eq ${structure} and ${cat(y.assetCategoryID)}`, 200, page, 'id,title,contentFields');
        if (!Array.isArray(j.items)) throw new Error('the Income Tax site sent an unexpected answer');
        for (const i of j.items) {
          const f = (i.contentFields || []).find(x => x.name === 'reportFile'), doc = (f && f.contentFieldValue && f.contentFieldValue.document) || {};
          const title = String(i.title || '').replace(/\s+/g, ' ').trim(), at = title.indexOf(' : ');
          out.set('d' + i.id, { key: 'd' + i.id, type, num: at > 0 ? title.slice(0, at) : title, name: at > 0 ? title.slice(at + 3) : String(val(i, 'summary')).slice(0, 400), date: String(val(i, 'circularNotificationDate')).slice(0, 10), url: doc.contentUrl || '' });
        }
        if (page * 200 >= j.totalCount) break;
      }
      process.stdout.write(`  ${type}s ${y.year}, ${out.size} found\r`);
    }
  }
  return [...out.values()];
}

async function send(key, asked, state) {
  const run = Math.floor(Date.now() / 1000), errors = [];
  for (const b of BOOKS) {
    try {
      say(b.name + ': reading');
      const { filter, year } = await sectionFilter(b), used = new Set();
      const secs = await readAll(filter, 'sec', used);
      const rules = await readAll(`${cat(b.rules)} and contentStructureId eq 36100`, 'rule', used);
      const all = secs.concat(rules);
      say(`${b.name}: ${secs.length} sections, ${rules.length} rules. Sending to the website`);
      /* in small lots, so shared hosting does not time out */
      for (let i = 0; i < all.length;) {
        let size = 0, n = 0;
        while (i + n < all.length && n < 60 && size < 1500000) size += all[i + n++].html.length;
        await site(key, { do: 'items', book: b.id, run, items: all.slice(i, i + n) });
        i += n;
        process.stdout.write(`  ${i} of ${all.length}\r`);
      }
      const r = await site(key, { do: 'finish', book: b.id, run, sec: secs.length, rule: rules.length, upto: year });
      errors.push(...r.errors);
      say(b.name + ': done');
    } catch (e) { errors.push(b.name + ': ' + why(e)); say(b.name + ' FAILED: ' + why(e)); }
  }
  try {
    say('Income-tax notifications and circulars: reading' + (state.docs ? '' : ' (first time: all years)'));
    const docs = await readDocs(!state.docs), book = 'income-tax-updates';
    say(docs.length + ' found. Sending to the website');
    for (let i = 0; i < docs.length; i += 200) {
      await site(key, { do: 'docs', book, run, items: docs.slice(i, i + 200) });
      process.stdout.write(`  ${Math.min(i + 200, docs.length)} of ${docs.length}\r`);
    }
    await site(key, { do: 'docs-finish', book, run });
    if (docs.length) state.docs = 1;
  } catch (e) { errors.push('Income-tax notifications: ' + why(e)); say('Notifications FAILED: ' + why(e)); }
  await site(key, { do: 'done', run, asked, errors });
  return errors.length;
}

/* today's date and minutes in India */
function india() {
  const d = new Date(Date.now() + 330 * 60000);
  return { day: d.toISOString().slice(0, 10), min: d.getUTCHours() * 60 + d.getUTCMinutes() };
}

(async () => {
  const key = readKey();
  if (!key) { say('No key. Run SETUP.bat first.'); process.exit(1); }
  /* one at a time */
  const lock = here('running.lock');
  try { if (Date.now() - fs.statSync(lock).mtimeMs < 3600000) { say('Already running.'); return; } } catch (e) { }
  const state = JSON.parse(read('state.json', '{}'));
  const due = process.argv.includes('--if-due'), now = india();
  const asked = (await site(key)).requested;
  const daily = now.min >= 14 * 60 + 50 && state.day !== now.day && !(state.tries >= 3 && state.tried === now.day);
  if (due && !daily && !(asked && asked !== state.asked)) return;
  fs.writeFileSync(lock, String(process.pid));
  try {
    state.tries = state.tried === now.day ? (state.tries || 0) + 1 : 1; state.tried = now.day; state.asked = asked;
    fs.writeFileSync(here('state.json'), JSON.stringify(state));
    const failed = await send(key, asked, state);
    if (!failed && now.min >= 14 * 60 + 50) state.day = now.day;
    fs.writeFileSync(here('state.json'), JSON.stringify(state));
    say(failed ? 'Finished with ' + failed + ' problem(s).' : 'Finished. All sent.');
    process.exitCode = failed ? 1 : 0;
  } finally { fs.rmSync(lock, { force: true }); }
})().catch(e => { say('FAILED: ' + why(e)); process.exitCode = 1; });
