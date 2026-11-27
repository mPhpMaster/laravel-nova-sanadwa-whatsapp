@php($t = __('whatsapp::whatsapp.diagnostics'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $t['title'] }}</title>
<style>
  :root{--bg:#f3f4f6;--card:#fff;--text:#111827;--muted:#6b7280;--line:#e5e7eb;--ok:#059669;--bad:#e11d48;--warn:#d97706;--brand:#25d366;--code:#f9fafb}
  html.dark{--bg:transparent;--card:#1e293b;--text:#e5e7eb;--muted:#94a3b8;--line:#334155;--code:#0f172a}
  *{box-sizing:border-box}
  body{margin:0;font-family:Nunito,system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:var(--bg);color:var(--text);font-size:14px}
  .wrap{display:grid;gap:16px;padding:2px}
  .card{background:var(--card);border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:16px 18px}
  h1{font-size:20px;margin:4px 0 2px}
  h2{font-size:15px;margin:0 0 12px;display:flex;align-items:center;gap:8px}
  .muted{color:var(--muted)}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
  .kv{border:1px solid var(--line);border-radius:10px;padding:10px 12px}
  .kv b{display:block;font-size:12px;color:var(--muted);font-weight:600;margin-bottom:4px}
  .ok{color:var(--ok)} .bad{color:var(--bad)} .warn{color:var(--warn)}
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;background:rgba(127,127,127,.15)}
  .pill.ok{background:rgba(5,150,105,.14)} .pill.bad{background:rgba(225,29,72,.14)} .pill.warn{background:rgba(217,119,6,.16)}
  table{width:100%;border-collapse:collapse}
  th,td{text-align:start;padding:8px;border-bottom:1px solid var(--line);vertical-align:top}
  th{font-size:12px;color:var(--muted)}
  input,select,textarea{width:100%;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--code);color:var(--text);font:inherit}
  label{display:block;font-size:12px;color:var(--muted);margin:8px 0 4px}
  .row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}
  button{background:var(--brand);color:#111;border:0;border-radius:8px;padding:9px 16px;font:inherit;font-weight:700;cursor:pointer;margin-top:12px}
  button.ghost{background:transparent;color:var(--text);border:1px solid var(--line);padding:5px 10px;margin:0;font-weight:600}
  button:disabled{opacity:.5;cursor:wait}
  pre{background:var(--code);border:1px solid var(--line);border-radius:8px;padding:10px;overflow:auto;max-height:320px;direction:ltr;text-align:left;white-space:pre-wrap;word-break:break-word;font-size:12px;margin:8px 0 0}
  .ltr{direction:ltr;unicode-bidi:embed}
  details summary{cursor:pointer}
  .result{margin-top:12px;border-radius:10px;padding:10px 12px;display:none}
  .result.show{display:block}
  .result.ok{background:rgba(5,150,105,.1)} .result.bad{background:rgba(225,29,72,.1)}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>{{ $t['title'] }}</h1>
    <div class="muted">{{ $t['intro'] }}</div>
  </div>

  <div class="card">
    <h2>{{ $t['status'] }} <button class="ghost" onclick="loadStatus()">{{ $t['refresh'] }}</button></h2>
    <div class="grid" id="status"><div class="muted">…</div></div>
    <div class="grid" id="remote" style="margin-top:10px"></div>
  </div>

  <div class="card">
    <h2>{{ $t['templates'] }}</h2>
    <div id="templates" class="muted">…</div>
  </div>

  <div class="card">
    <h2>{{ $t['send'] }}</h2>
    <div class="muted">{{ $t['send_help'] }}</div>
    <div class="row">
      <div><label>{{ $t['to'] }}</label><input id="to" class="ltr" placeholder="{{ config('whatsapp.phone.example') }}"></div>
      <div><label>{{ $t['mode'] }}</label>
        <select id="mode" onchange="modeChanged()"><option value="text">{{ $t['mode_text'] }}</option><option value="template">{{ $t['mode_template'] }}</option></select></div>
    </div>
    <div id="textBox"><label>{{ $t['text'] }}</label><textarea id="text" rows="3"></textarea></div>
    <div id="tplBox" style="display:none">
      <div class="row">
        <div><label>{{ $t['template'] }}</label><select id="template" onchange="tplChanged()"></select></div>
        <div id="imgBox" style="display:none"><label>{{ $t['image_url'] }}</label><input id="image_url" class="ltr" placeholder="https://…"></div>
      </div>
      <div id="params" class="row"></div>
    </div>
    <button id="sendBtn" onclick="send()">{{ $t['send_btn'] }}</button>
    <div id="sendResult" class="result"></div>
  </div>

  <div class="card">
    <h2>{{ $t['webhook'] }}</h2>
    <div class="muted">{{ $t['webhook_help'] }}</div>
    <div class="row">
      <div><label>{{ $t['from'] }}</label><input id="from" class="ltr" placeholder="{{ config('whatsapp.phone.example') }}"></div>
      <div><label>{{ $t['shape'] }}</label><select id="shape"><option value="live">{{ $t['shape_live'] }}</option><option value="docs">{{ $t['shape_docs'] }}</option></select></div>
    </div>
    <button id="hookBtn" onclick="hookTest()">{{ $t['webhook_btn'] }}</button>
    <div id="hookResult" class="result"></div>
  </div>

  <div class="card">
    <h2>{{ $t['failures'] }} <button class="ghost" onclick="loadFailures()">{{ $t['refresh'] }}</button></h2>
    <div id="failures" class="muted">…</div>
  </div>

  <div class="card">
    <h2>{{ $t['deliveries'] }} <button class="ghost" onclick="loadDeliveries()">{{ $t['refresh'] }}</button></h2>
    <div class="muted">{{ $t['deliveries_help'] }}</div>
    <div id="deliveries" class="muted" style="margin-top:8px">…</div>
  </div>
</div>

<script>
(function () { try { if (window.parent && window.parent.document.documentElement.classList.contains('dark')) document.documentElement.classList.add('dark'); } catch (e) {} })();
const T = @json($t);
const R = {
  status: @json(route('whatsapp.diagnostics.status')),
  send: @json(route('whatsapp.diagnostics.send')),
  hook: @json(route('whatsapp.diagnostics.webhook-test')),
  failures: @json(route('whatsapp.diagnostics.failures')),
  deliveries: @json(route('whatsapp.diagnostics.deliveries')),
};
const csrf = document.querySelector('meta[name=csrf-token]').content;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const TZ = @json(\MPhpMaster\NovaSanadwaWhatsApp\WhatsApp::timezone());
const when = s => s ? new Date(s).toLocaleString(@json(str_replace('_', '-', app()->getLocale())) + '-u-nu-latn', {timeZone: TZ, dateStyle: 'short', timeStyle: 'short'}) : '—';
const yes = (v, good = true) => `<span class="pill ${v ? (good ? 'ok' : 'bad') : (good ? 'bad' : 'ok')}">${v ? T.yes : T.no}</span>`;
let templates = [];

async function api(url, body) {
  const r = await fetch(url, body ? {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)} : {headers: {'Accept': 'application/json'}});
  let j = null; try { j = await r.json(); } catch (e) {}
  return {status: r.status, json: j};
}
const kv = (k, v) => `<div class="kv"><b>${esc(k)}</b>${v}</div>`;
const remote = (name, r) => {
  if (!r) return '';
  const head = r.ok ? `<span class="pill ok">✓ ${r.status} · ${r.ms ?? ''}ms</span>` : `<span class="pill bad">✗ ${esc(r.status ?? '')} ${esc(r.error ?? r.json?.code ?? '')}</span>`;
  return kv(name, head + `<details><summary class="muted">${T.details}</summary><pre>${esc(JSON.stringify(r.json ?? r.body ?? r.error, null, 2))}</pre></details>`);
};

async function loadStatus() {
  const {json: s} = await api(R.status);
  if (!s) { document.getElementById('status').innerHTML = `<span class="bad">${T.load_failed}</span>`; return; }
  document.getElementById('status').innerHTML = [
    kv(T.driver, `<span class="pill ${s.driver === 'sanadwa' ? 'ok' : 'warn'}">${esc(s.driver)}</span>`),
    kv(T.configured, yes(s.configured)),
    kv(T.key, `<span class="ltr">${esc(s.key_prefix ?? '—')}</span>`),
    kv(T.phone_number_id, `<span class="ltr">${esc(s.phone_number_id ?? '—')}</span>`),
    kv(T.secret, yes(s.secret_set)),
    kv(T.webhook_url, `<span class="ltr" style="word-break:break-all">${esc(s.webhook_url ?? '—')}</span>`),
    kv(T.last_webhook, when(s.last_webhook)),
    kv(T.last_inbound, when(s.last_inbound)),
    kv(T.sent_24h, `${s.sent_24h} · <span class="${s.failed_24h ? 'bad' : 'ok'}">${T.failed}: ${s.failed_24h}</span>`),
    kv(T.site_name, esc(s.site_name)),
    kv(T.used_templates, `<span class="ltr">${esc(s.otp_template ?? '—')} · ${esc(s.message_template ?? '—')} · ${esc(s.image_template ?? '—')} (${esc(s.template_language)})</span>`),
  ].join('');
  document.getElementById('remote').innerHTML = remote(T.health, s.health) + remote(T.balance, s.balance) + remote(T.numbers, s.numbers);

  const tp = s.templates;
  if (!tp) { document.getElementById('templates').innerHTML = T.not_sanadwa; return; }
  templates = tp.rows || [];
  const used = [s.otp_template, s.message_template, s.image_template].filter(Boolean);
  document.getElementById('templates').innerHTML = !tp.ok ? `<span class="bad">${esc(tp.status)} ${esc(tp.error)}</span>` : (templates.length ? `<table><tr><th>${T.name}</th><th>${T.language}</th><th>${T.category}</th><th>${T.state}</th><th>${T.params}</th><th>${T.header}</th></tr>` +
    templates.map(t => {
      const st = String(t.status || '').toUpperCase();
      const cls = st === 'APPROVED' ? 'ok' : (st === 'REJECTED' ? 'bad' : 'warn');
      return `<tr><td class="ltr">${esc(t.name)} ${used.includes(t.name) ? '⭐' : ''}</td><td>${esc(t.language)}</td><td>${esc(t.category)}</td><td><span class="pill ${cls}">${esc(T.states[st] ?? st)}</span>${t.reason ? `<div class="bad">${esc(t.reason)}</div>` : ''}</td><td>${t.params}</td><td>${esc(t.header ?? '—')}</td></tr>`;
    }).join('') + '</table>' + `<div class="muted" style="margin-top:6px">⭐ ${T.used_mark}</div>` : T.no_templates);
  const sel = document.getElementById('template');
  sel.innerHTML = templates.map(t => `<option value="${esc(t.name)}">${esc(t.name)} (${esc(T.states[String(t.status || '').toUpperCase()] ?? t.status)})</option>`).join('');
  tplChanged();
}

function modeChanged() {
  const tpl = document.getElementById('mode').value === 'template';
  document.getElementById('tplBox').style.display = tpl ? '' : 'none';
  document.getElementById('textBox').style.display = tpl ? 'none' : '';
}
function tplChanged() {
  const t = templates.find(x => x.name === document.getElementById('template').value);
  const n = t ? t.params : 0;
  document.getElementById('params').innerHTML = Array.from({length: n}, (_, i) => `<div><label>\u007b\u007b${i + 1}\u007d\u007d</label><input class="param"></div>`).join('');
  document.getElementById('imgBox').style.display = t && t.header === 'IMAGE' ? '' : 'none';
}
function show(id, ok, html) { const el = document.getElementById(id); el.className = 'result show ' + (ok ? 'ok' : 'bad'); el.innerHTML = html; }

async function send() {
  const b = document.getElementById('sendBtn'); b.disabled = true;
  const mode = document.getElementById('mode').value;
  const body = {to: document.getElementById('to').value, mode, text: document.getElementById('text').value,
    template: document.getElementById('template').value, params: [...document.querySelectorAll('.param')].map(i => i.value),
    image_url: document.getElementById('imgBox').style.display === 'none' ? null : document.getElementById('image_url').value || null};
  const {status, json: j} = await api(R.send, body);
  b.disabled = false;
  if (!j || status === 422) { show('sendResult', false, `<b>${T.check_fields}</b><pre>${esc(JSON.stringify(j?.errors ?? j, null, 2))}</pre>`); return; }
  show('sendResult', j.ok, j.ok ? `✓ ${T.sent_ok} <span class="ltr">${esc(j.to)}</span> · ${j.took_ms}ms<div class="muted ltr">${esc(j.message_id ?? '')}</div>` : `✗ ${T.send_failed} <span class="ltr">${esc(j.to)}</span><pre>${esc(j.error)}</pre>`);
  loadFailures();
}

async function hookTest() {
  const b = document.getElementById('hookBtn'); b.disabled = true;
  const {json: j} = await api(R.hook, {from: document.getElementById('from').value, shape: document.getElementById('shape').value});
  b.disabled = false;
  show('hookResult', j && j.ok, j && j.ok ? `✓ ${T.webhook_ok}<pre>${esc(JSON.stringify(j.body, null, 2))}</pre>` : `✗ ${esc(j?.error ?? (T.webhook_bad + ' ' + (j?.status ?? '')))}`);
  loadDeliveries(); loadStatus();
}

async function loadFailures() {
  const {json: rows} = await api(R.failures);
  document.getElementById('failures').innerHTML = rows && rows.length ? `<table><tr><th>${T.time}</th><th>${T.phone}</th><th>${T.message}</th><th>${T.reason}</th></tr>` +
    rows.map(r => `<tr><td>${r.url ? `<a href="${esc(r.url)}" target="_top">${when(r.created_at)}</a>` : when(r.created_at)}</td><td class="ltr">+${esc(String(r.phone ?? '').replace(/^\+/, ''))}</td><td>${esc((r.template ? '[' + r.template + '] ' : '') + (r.body ?? '')).slice(0, 120)}</td><td class="bad">${esc(r.error)}</td></tr>`).join('') + '</table>' : `<span class="ok">${T.no_failures}</span>`;
}

async function loadDeliveries() {
  const {json: rows} = await api(R.deliveries);
  document.getElementById('deliveries').innerHTML = rows && rows.length ? `<table><tr><th>${T.time}</th><th>${T.event}</th><th>${T.signature}</th><th>${T.result}</th></tr>` +
    rows.map(r => `<tr><td>${when(r.created_at)}</td><td class="ltr">${esc(r.event ?? '—')}</td><td>${yes(r.signature_ok)}</td><td>${esc(r.response_status ?? '')} ${esc(r.note ?? '')}<details><summary class="muted">${T.details}</summary><pre>${esc(JSON.stringify(r.headers, null, 2))}</pre><pre>${esc((() => { try { return JSON.stringify(JSON.parse(r.body), null, 2); } catch (e) { return r.body; } })())}</pre></details></td></tr>`).join('') + '</table>' : T.no_deliveries;
}

loadStatus(); loadFailures(); loadDeliveries();
</script>
</body>
</html>
