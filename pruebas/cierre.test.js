// Cambio de año: desde el 01-01-2027 sigue a la vista todo lo que no está facturado al 100 %, y el CRM se recarga al cambiar el día.
// La fecha se fija en el 04-01-2027. Uso: node cierre.test.js ../app/index.html
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const { JSDOM, VirtualConsole } = require('jsdom');
const vc = new VirtualConsole(); const errores = [];
vc.on('jsdomError', e => { if (!/fetch|api\.php|Network|Could not parse CSS|navigation/i.test(String(e.message))) errores.push(e.message); });
const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc,
  beforeParse(win) { const R = win.Date; win.__ahora = new R(2027, 0, 4, 12).getTime();
    win.Date = class extends R { constructor(...a) { if (a.length) super(...a); else super(win.__ahora); } static now() { return win.__ahora; } }; } });
const w = dom.window, doc = w.document, E = s => w.eval(s);
let f = 0; const ok = (c, m) => { console.log((c ? '  ✓ ' : '  ✗ ') + m); if (!c) f++; };
E(`window.__toasts=[];toast=m=>window.__toasts.push(m);S=cleanSeed();S.mode='real';S.config.auto={on:false};
  S.users=[{id:'g1',name:'Marcela Ibarra',role:'gerente',equipo:''},{id:'e1',name:'Paula Cifuentes',role:'ejecutivo',equipo:'Norte'},{id:'e2',name:'Daniela Rojas',role:'ejecutivo',equipo:'Sur'}];S.currentUser='e1';
  S.companies.push({id:'cA',legalName:'Eólica Pampa Alta SpA',tradeName:'Pampa Alta',industry:'Energía',sites:[],createdAt:todayIso});
  const mk=(n,etapa,status,stage,extra={},x={})=>S.opps.push({id:'o'+n,code:'OP-261201-0'+n,name:'Opp '+n,companyId:'cA',ownerId:'e1',crm:true,status,stage,prob:50,contactIds:[],services:[],history:[],stageEnteredAt:'2026-12-01',createdAt:'2026-12-01',closeDate:'2027-02-01',x:{nombre:'Opp '+n,etapa,mesImpl:'2027-01-01',seOneShot:10000000,...x},...extra});
  mk(1,'Pipeline','abierta','oferta');mk(2,'Upside','abierta','seguimiento');mk(3,'Forecast','abierta','negociacion');
  mk(4,'Booking','ganada','adjudicada',{wonAt:'2026-12-15'},{adjOneShot:50000000,mgeAdj:.2});
  mk(5,'Booking','ganada','adjudicada',{wonAt:'2026-12-10'},{adjOneShot:20000000,mgeAdj:.2});
  mk(6,'No adjudicado','perdida','oferta',{lostAt:'2026-12-05',cierre:'No adjudicado'});mk(7,'Desierto','perdida','oferta',{lostAt:'2026-12-05',cierre:'Desierto'});
  mk(8,'Booking','ganada','adjudicada',{wonAt:'2027-01-04'},{adjOneShot:30000000,mgeAdj:.2});
  mk(9,'Booking','ganada','adjudicada',{wonAt:'2026-11-10',ownerId:'e2'},{adjMensual:1000000,mgeAdj:.2});
  S.invoices=[{id:'i5',oppId:'o5',number:'500',date:'2026-12-20',net:20000000,iva:3800000,total:23800000,status:'Emitida'}];
  location.hash='oportunidades';UI.oppView='kanban';render()`);
const col = n => [...doc.querySelectorAll('.kanban .col')].find(c => c.querySelector('h2').textContent.startsWith(n));
const tiene = (n, id) => !!(col(n) && col(n).querySelector(`.card[data-id="${id}"]`));
const cab = () => col('Booking').querySelector('.col-h').textContent;

console.log('1. Kanban el 4 de enero de 2027');
ok(E('todayIso') === '2027-01-04', 'la prueba corre en 2027');
ok(tiene('Pipeline', 'o1') && tiene('Upside', 'o2') && tiene('Forecast', 'o3'), 'siguen Pipeline, Upside y Forecast');
ok(tiene('Booking', 'o4') && /Cierre 2026/.test(col('Booking').querySelector('[data-id="o4"]').textContent), 'sigue el Booking de 2026 sin facturar, con la marca «Cierre 2026»');
ok(tiene('Booking', 'o8') && !/Cierre 20/.test(col('Booking').querySelector('[data-id="o8"]').textContent), 'el de este año va sin marca');
ok(!['o5', 'o6', 'o7'].some(id => doc.querySelector(`.kanban .card[data-id="${id}"]`)), 'no salen las facturadas, No adjudicadas ni Desiertas de 2026');
ok(/\$80 MM/.test(cab()) && /Total cerrado 2027: \$30 MM/.test(col('Booking').textContent), 'la columna suma lo por facturar ($80 MM) y el total cerrado 2027 solo lo de 2027 ($30 MM)');
ok(/Incluye 1 de 2026 con \$50 MM por facturar/.test(col('Booking').textContent), 'dice cuánto viene de 2026');
E(`UI.oppYear='2026';render()`);
ok(tiene('Booking', 'o4') && !tiene('Booking', 'o8') && tiene('Facturado', 'o5') && /\$70 MM/.test(cab()), 'al elegir 2026 se ve solo lo de ese año, con su total cerrado');
E(`UI.oppYear='';S.currentUser='g1';render()`);
ok(tiene('Booking', 'o9') && /Incluye 2 de 2026 con \$62 MM/.test(col('Booking').textContent), 'el gerente suma los Booking con saldo de todos');
E(`S.currentUser='e1';render()`);

console.log('2. Listado');
E(`UI.oppView='tabla';render()`);
const filas = () => [...doc.querySelectorAll('#main tbody tr[data-id]')].map(r => r.dataset.id).sort().join();
ok(doc.querySelector('[data-filter="oppStatus"]').value === 'vigentes' && filas() === 'o1,o2,o3,o4,o8', 'parte en «Vigentes»: abiertas y Booking con saldo');
E(`UI.oppStatus='abierta';render()`); ok(filas() === 'o1,o2,o3', '«Abiertas» sigue disponible');

console.log('3. Facturar en 2027 un Booking de 2026');
const factura = (opp, net, num) => { E(`openModal(invoiceForm('${opp}'))`); const fm = doc.querySelector('form[data-form="invoice"]');
  Object.entries({ number: num, date: '2027-01-04', net, iva: '' }).forEach(([k, v]) => { fm.querySelector(`[name="${k}"]`).value = v; });
  fm.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true })); E('closeModal()'); };
E(`UI.oppView='kanban';render()`); factura('o4', '20000000', '601'); E('render()');
ok(E(`invoicedIn('2027')`) === 20000000 && tiene('Booking', 'o4') && /\$60 MM/.test(cab()), 'la factura suma a 2027; facturada en parte, sigue en Booking y baja el saldo');
factura('o4', '30000000', '602'); E('render()');
ok(!tiene('Booking', 'o4') && tiene('Facturado', 'o4'), 'al 100 % pasa a Facturado de 2027');

console.log('3b. No sale hasta completar la facturación, el año que sea');
// Contrato de 24 meses por $1 MM mensual, cerrado en 2026, visto en 2028 y 2029
const abrirEn = (anio, facturas, x) => { const d = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc,
    beforeParse(win) { const R = win.Date, t = new R(anio, 5, 15, 12).getTime(); win.Date = class extends R { constructor(...a) { if (a.length) super(...a); else super(t); } static now() { return t; } }; } });
  d.window.eval(`S=cleanSeed();S.mode='real';S.config.auto={on:false};S.companies.push({id:'cA',legalName:'Pampa',tradeName:'Pampa',industry:'Energía',sites:[],createdAt:todayIso});
    S.opps.push({id:'oL',code:'OP-261101-01',name:'Largo',companyId:'cA',ownerId:S.currentUser,crm:true,status:'ganada',stage:'adjudicada',prob:100,wonAt:'2026-11-10',contactIds:[],services:[],history:[],stageEnteredAt:'2026-11-10',createdAt:'2026-11-01',closeDate:'2026-11-10',x:${JSON.stringify({ nombre: 'Largo', etapa: 'Booking', mesImpl: '2027-01-01', adjMensual: 1000000, mgeAdj: 0.2, duracion: 24, ...x })}});
    S.invoices=${JSON.stringify(facturas.map((q, i) => ({ id: 'i' + i, oppId: 'oL', number: String(i), date: q[0], net: q[1], iva: 0, total: q[1], status: 'Emitida' })))};location.hash='oportunidades';UI.oppView='kanban';render()`);
  const c = n => [...d.window.document.querySelectorAll('.kanban .col')].find(c => c.querySelector('h2').textContent.startsWith(n));
  const r = { bk: !!c('Booking').querySelector('[data-id="oL"]'), fc: !!c('Facturado').querySelector('[data-id="oL"]'), txt: c('Booking').textContent, pct: d.window.eval(`invPct(byId(S.opps,'oL'))`) };
  d.window.eval(`UI.oppView='tabla';render()`); r.vig = !!d.window.document.querySelector('#main tr[data-id="oL"]'); d.window.close(); return r; };
let q = abrirEn(2028, [['2027-12-20', 12000000]]);
ok(q.bk && q.vig && q.pct === 50 && /Cierre 2026/.test(q.txt) && /Incluye 1 de 2026 con \$12 MM por facturar/.test(q.txt), 'en 2028, con el primer año facturado, un contrato de 24 meses sigue en Booking con $12 MM por facturar');
q = abrirEn(2029, [['2027-12-20', 12000000], ['2028-12-20', 11900000]]);
ok(q.bk && q.vig && q.pct === 99, 'en 2029, con 99,6 % facturado, sigue: no se redondea a 100 %');
q = abrirEn(2029, [['2027-12-20', 12000000], ['2028-12-20', 11900000], ['2029-01-10', 99990]]);
ok(!q.bk && q.fc && !q.vig, 'al completar el 100 % pasa a Facturado de 2029, aunque falten unos pesos por redondeo');
q = abrirEn(2028, [['2027-06-20', 6000000]], { duracion: 6 });
ok(!q.bk && !q.vig, 'un contrato de 6 meses se completa con 6 meses facturados');
q = abrirEn(2029, [['2027-12-20', 11000000]], { duracion: '' });
ok(q.bk && /\$1 MM por facturar/.test(q.txt), 'sin duración se cuentan 12 meses');

console.log('4. Lo mismo en el resumen que leerá Joan');
const src = fs.readFileSync(path.join(__dirname, '../app/api.php'), 'utf8');
const php = src.slice(src.indexOf('function x27Calc('), src.indexOf('function mailDe('));
const xs = E(`JSON.stringify(S.opps.filter(o=>o.status==='ganada').map(o=>o.x))`);
const enPhp = execFileSync('php', ['-r', php + 'echo json_encode(array_map("x27Contrato", json_decode(stream_get_contents(STDIN))));'], { input: xs, encoding: 'utf8' });
ok(JSON.stringify(JSON.parse(enPhp)) === E(`JSON.stringify(S.opps.filter(o=>o.status==='ganada').map(o=>valorContrato27(o.x)))`), 'el servidor y la pantalla calculan igual el valor del contrato');

const xt = [{ adjMensual: 1000000, duracion: 24, adjOneShot: 500000 }, { adjMensual: 1000000 }, { sf: 2000000, seOneShot: 3000000, duracion: 36 }, { adjOneShot: 7000000, duracion: 24 }];
const tPhp = execFileSync('php', ['-r', php + 'echo json_encode(array_map("x27TotalFacturar", json_decode(stream_get_contents(STDIN))));'], { input: JSON.stringify(xt), encoding: 'utf8' });
ok(JSON.stringify(JSON.parse(tPhp)) === E(`JSON.stringify(${JSON.stringify(xt)}.map(x=>totalFacturar({status:'ganada',x})))`) && JSON.parse(tPhp)[0] === 24500000, 'y también todo lo que hay que facturar');

(async () => {
  console.log('5. Cambio de día con la pestaña abierta');
  E(`window.__rec=0;recargarPagina=()=>{window.__rec++};clearTimeout(STORE.timer);STORE.timer=null;STORE.mode='servidor';setPend(false);render()`);
  const intento = async () => { E('window.__rec=0'); await E('revisarDia()'); return E('__rec'); };
  ok(await intento() === 0, 'el mismo día no recarga');
  w.__ahora += 86400000;
  E(`openModal(invoiceForm('o8'))`); ok(await intento() === 0, 'con un formulario abierto espera');
  E(`closeModal();STORE.timer=1`); ok(await intento() === 0, 'con un guardado en curso espera');
  E(`STORE.timer=null;STORE.mode='servidor';setPend(true)`); ok(await intento() === 0, 'con cambios que no han llegado al servidor espera');
  E(`setPend(false);S.leads.push({id:'l1',code:'PR-2027-0001',name:'x',companyId:'cA',contactId:'',stage:'Identificado',ownerId:'e1',vars:{},createdAt:todayIso,source:'',problem:'',service:'',nextAction:'',nextActionDate:''});openEntity('lead','l1')`);
  ok(E('hayEdicion()') === false, 'abrir una ficha sin tocarla no cuenta como edición');
  doc.querySelector('#leadForm [name=v_fit]').value = '1'; ok(await intento() === 0, 'con una opción elegida y sin guardar espera');
  E('closeDrawer()'); ok(await intento() === 1, 'si no hay nada pendiente, se recarga solo');
  ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores[0] : ''));
  console.log(f ? `\n${f} pruebas fallaron` : '\nTodo bien'); process.exit(f ? 1 : 0);
})();
