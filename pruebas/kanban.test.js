// Kanban de oportunidades interactivo: arrastrar una tarjeta a otra columna, o usar «Mover» (celular y teclado).
// Upside, Booking y los cierres sin venta piden sus datos; las cerradas se pueden devolver, salvo un Booking con facturas.
// El servidor vuelve a revisar todo al guardar (permisos.test.php y guardado.test.php, sección «Mover»).
// Uso: node kanban.test.js ../app/index.html
const fs = require('fs');
const { JSDOM, VirtualConsole } = require('jsdom');
const vc = new VirtualConsole(); const errores = [];
vc.on('jsdomError', e => { if (!/fetch|api\.php|Network|Could not parse CSS/i.test(String(e.message))) errores.push(e.message); });
const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc });
const w = dom.window, doc = w.document, E = s => w.eval(s);
let f = 0; const ok = (c, m) => { console.log((c ? '  ✓ ' : '  ✗ ') + m); if (!c) f++; };
E(`window.__toasts=[];toast=m=>window.__toasts.push(m);`);
const ultimoToast = () => E('window.__toasts[window.__toasts.length-1]||""');
const opp = id => E(`JSON.parse(JSON.stringify(byId(S.opps,'${id}')||null))`);
const modal = () => doc.querySelector('#modalLayer');
function enviar(sel, valores) {
  const form = doc.querySelector(sel); if (!form) throw new Error('No encontré el formulario ' + sel);
  for (const [k, v] of Object.entries(valores)) { const el = form.querySelector(`[name="${k}"]`); if (!el) throw new Error('Falta el campo ' + k); el.value = v; }
  form.dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
}
// Arrastre simulado: jsdom no trae DataTransfer, así que se pasa uno mínimo
function soltar(id, destino) {
  const col = doc.querySelector(`[data-drop="${destino}"]`); if (!col) return false;
  const card = doc.querySelector(`[data-drag="${id}"]`);
  const dt = { _v: '', setData(_, v) { this._v = v; }, getData() { return this._v; } };
  if (card) { const ev = new w.Event('dragstart', { bubbles: true }); ev.dataTransfer = dt; card.dispatchEvent(ev); } else dt._v = id;
  const over = new w.Event('dragover', { bubbles: true, cancelable: true }); col.dispatchEvent(over);
  const ev = new w.Event('drop', { bubbles: true, cancelable: true }); ev.dataTransfer = dt; col.dispatchEvent(ev);
  return true;
}
const clic = sel => { const el = doc.querySelector(sel); if (!el) throw new Error('No encontré ' + sel); el.dispatchEvent(new w.MouseEvent('click', { bubbles: true, cancelable: true })); };

const USERS = [{ id: 'g1', name: 'Marcela Ibarra', role: 'gerente', equipo: '' }, { id: 'sN', name: 'Rodrigo Salinas', role: 'subgerente', equipo: 'Norte' },
  { id: 'eN1', name: 'Paula Cifuentes', role: 'ejecutivo', equipo: 'Norte' }, { id: 'eN2', name: 'Tomás Vergara', role: 'ejecutivo', equipo: 'Norte' },
  { id: 'eS1', name: 'Daniela Rojas', role: 'ejecutivo', equipo: 'Sur' }];
const O = (id, ownerId, extra, x) => `{id:'${id}',code:'OP-261120-${id.slice(1)}',name:'Oportunidad ${id}',companyId:'cA',siteId:'',ownerId:'${ownerId}',status:'abierta',stage:'oferta',prob:10,crm:true,
  contactIds:[],services:[],history:[],stageEnteredAt:addDays(-10),createdAt:addDays(-20),closeDate:addDays(30),nextAction:'Llamar',nextActionDate:addDays(2)${extra ? ',' + extra : ''},
  x:{nombre:'Oportunidad ${id}',etapa:'Pipeline',tipoVenta:'Nueva',origen:'Interno',sf:10000000,mesCierre:'2027-02-01',mesImpl:'2027-04-01',duracion:12,obs:''${x ? ',' + x : ''}}}`;
const como = (quien, opps) => E(`S=cleanSeed();S.mode='real';S.users=${JSON.stringify(USERS)};S.currentUser='${quien}';UI.alcance='';UI.oppView='kanban';
  S.companies.push({id:'cA',legalName:'Eólica Pampa Alta SpA',tradeName:'Eólica Pampa Alta',industry:'Energía',sites:[],createdAt:todayIso});
  S.opps=[${opps.join(',')}];S.tasks=[];S.audit=[];location.hash='oportunidades';render();`);

console.log('1. Tarjetas que se pueden mover y columnas donde soltar');
como('sN', [O('o1', 'sN'), O('o2', 'eN1', "stage:'negociacion',prob:70", "etapa:'Forecast',fechaPropuesta:'2026-11-01'"), O('o3', 'eN2', "fx:{id:'9',title:'CM-261001-01-X',estado:'Pipeline'},crm:false"),
  O('o4', 'eN1', "stage:'adjudicada',status:'ganada',prob:100,wonAt:todayIso,wonDoc:'OC 1'", "etapa:'Booking',adjMensual:9000000"), O('o5', 'eN1', "stage:'adjudicada',status:'ganada',prob:100,wonAt:todayIso,wonDoc:'OC 2'", "etapa:'Booking',adjMensual:9000000")]);
E(`S.invoices.push({id:'f5',oppId:'o5',number:'1',date:todayIso,net:1000,iva:0,total:1000,status:'Emitida'});render()`);
ok(!!doc.querySelector('[data-drag="o1"][draggable="true"]') && !!doc.querySelector('[data-drag="o2"]') && !!doc.querySelector('[data-drag="o4"]'), 'las propias y del equipo se pueden arrastrar, también un Booking sin facturas');
ok(!!doc.querySelector('[data-drag="o1"] [data-action="moveMenu"]'), 'y tienen el botón «Mover» (para el celular o el teclado)');
ok(!doc.querySelector('[data-drag="o3"]'), 'la de una versión anterior, del Excel de Gerencia, no se arrastra');
ok(!doc.querySelector('[data-drag="o5"]') && !!doc.querySelector('.card[data-id="o5"]'), 'un Booking con facturas emitidas se ve, pero no se arrastra');
E(`moveStage('o5','negociacion')`);
ok(opp('o5').status === 'ganada' && /facturas emitidas o pagadas/.test(ultimoToast()), 'y forzarlo no lo saca de Booking: «' + ultimoToast() + '»');
const drops = [...doc.querySelectorAll('.kanban [data-drop]')].map(c => c.dataset.drop);
ok(JSON.stringify(drops) === JSON.stringify(['oferta', 'seguimiento', 'negociacion', 'adjudicado', 'adjudicada', 'noadj', 'desierto']), 'se suelta en las 7 etapas de la planilla (no en Facturado): ' + drops.join(', '));
ok(!/Postergada/.test(doc.querySelector('#main').textContent), 'ya no existe «Postergada»');
ok(!!doc.querySelector('.kanban.fija') && doc.querySelectorAll('.kanban .col > .col-top').length === doc.querySelectorAll('.kanban .col').length, 'los títulos de las columnas quedan fijos al bajar');
ok(E(`tcv(byId(S.opps,'o1'))`) === 90000000 && E(`tcv(byId(S.opps,'o4'))`) === 108000000, 'una abierta vale su aporte 2027 (9 meses) y un Booking, el contrato (12 meses)');

console.log('2. Pipeline a Upside: fecha de la oferta y código del proyecto');
soltar('o1', 'seguimiento');
ok(opp('o1').stage === 'oferta' && !!modal().querySelector('form[data-form="upside"]'), 'soltarla en Upside no la mueve: abre el formulario');
const err = () => modal().querySelector('[data-err]').textContent;
ok(modal().querySelector('[name=tipo]').value === 'Oferta', 'solo guardias: sugiere el código de Oferta (SSFF)');
enviar('form[data-form="upside"]', { fechaPropuesta: '', codigo: 'OF-900' });
ok(opp('o1').stage === 'oferta' && /fecha de entrega/.test(err()), 'sin fecha no pasa');
enviar('form[data-form="upside"]', { fechaPropuesta: '2026-12-01', codigo: '' });
ok(opp('o1').stage === 'oferta' && /Falta el código/.test(err()), 'sin código tampoco, salvo que se marque que aún no está');
E(`byId(S.opps,'o2').x.obs='Oferta (SSFF): OF-900'`);
enviar('form[data-form="upside"]', { codigo: 'of-900' });
ok(opp('o1').stage === 'oferta' && /ya está en OP-261120-2/.test(err()), 'un código repetido no se acepta: «' + err() + '»');
enviar('form[data-form="upside"]', { codigo: 'of-901' });
let o = opp('o1');
ok(o.stage === 'seguimiento' && o.prob === 30 && o.x.etapa === 'Upside' && o.x.fechaPropuesta === '2026-12-01' && o.x.obs === 'Oferta (SSFF): OF-901', 'pasa a Upside (30 %) con la fecha y el código al inicio de Observaciones');
ok(o.x.cambioEtapa === E('todayIso') && o.history.length === 1 && o.history[0].from === 'oferta' && o.history[0].by === 'sN', 'queda la fecha de cambio de etapa y quién la movió');
ok(E(`S.audit.some(a=>a.entity==='${o.code}'&&a.field==='Etapa'&&a.oldV==='Pipeline'&&a.newV==='Upside'&&a.userId==='sN')`), 'y en la auditoría');
ok(!!doc.querySelector('[data-drop="seguimiento"] [data-id="o1"]') && /Movida a Upside/.test(ultimoToast()), 'la tarjeta aparece en la nueva columna y avisa: «' + ultimoToast() + '»');
soltar('o1', 'seguimiento');
ok(opp('o1').history.length === 1, 'soltarla en la misma columna no hace nada');
soltar('o1', 'oferta');
ok(opp('o1').stage === 'oferta' && opp('o1').prob === 10, 'también se puede devolver a una etapa anterior');
soltar('o1', 'seguimiento'); E(`document.querySelector('form[data-form="upside"] [name=sinCodigo]').checked=true`); E(`byId(S.opps,'o1').x.obs=''`);
enviar('form[data-form="upside"]', { codigo: '' });
ok(opp('o1').stage === 'seguimiento' && E(`S.tasks.filter(t=>t.entityId==='o1'&&/^Pedir código de Oferta/.test(t.title)&&t.status==='Pendiente').length`) === 1, 'sin código a mano pasa igual y deja la tarea «Pedir código…»');
E(`openEntity('opp','o1')`);
ok(!!doc.querySelector('#drawerLayer [data-action="codProy"]'), 'la ficha avisa que falta el código y permite agregarlo');
E(`closeDrawer();ACTIONS.codProy({id:'o1'})`); enviar('form[data-form="upside"]', { codigo: 'OF-902' });
ok(/OF-902/.test(opp('o1').x.obs) && !E(`S.tasks.some(t=>t.entityId==='o1'&&t.auto==='codProy'&&isOpenTask(t))`), 'al agregarlo, la tarea se completa sola');

console.log('3. «Mover» sin arrastrar');
clic('[data-drag="o2"] [data-action="moveMenu"]');
ok(!doc.querySelector('#drawerLayer').innerHTML.trim(), 'el botón no abre la ficha');
const opciones = [...modal().querySelectorAll('[data-action="moveTo"]')].map(b => b.dataset.v + (b.disabled ? '*' : ''));
ok(JSON.stringify(opciones) === JSON.stringify(['oferta', 'seguimiento', 'negociacion*', 'adjudicado', 'adjudicada', 'noadj', 'desierto']), 'ofrece las 7 etapas (la actual desactivada): ' + opciones.join(', '));
clic('#modalLayer [data-action="moveTo"][data-v="adjudicado"]');
ok(opp('o2').stage === 'adjudicado' && opp('o2').prob === 90 && opp('o2').status === 'abierta' && !modal().innerHTML.trim(), 'Adjudicado queda en 90 % y sigue abierta: falta formalizar');
ok(/Monto adj\., MgE adj\./.test(ultimoToast()), 'y avisa lo que falta: «' + ultimoToast() + '»');
ok(doc.querySelector('.card[data-id="o2"]').classList.contains('x27-falta') && /Faltan \d datos/.test(doc.querySelector('.card[data-id="o2"]').textContent), 'la tarjeta queda ámbar con «Faltan N datos»');
E(`openEntity('opp','o2')`);
ok(!!doc.querySelector('#drawerLayer [data-action="moveMenu"]'), 'la ficha también tiene «Cambiar etapa»');
E('closeDrawer()');

console.log('4. Booking pide lo adjudicado, el mes de implementación, la fecha y el contrato u OC');
soltar('o2', 'adjudicada');
ok(opp('o2').status === 'abierta' && modal().querySelector('form[data-form="won"] [name=adjMensual]').value === '10000000', 'soltarla en Booking abre el formulario y propone lo cotizado');
enviar('form[data-form="won"]', { date: E('todayIso'), doc: '   ' });
ok(opp('o2').status === 'abierta' && /contrato u orden de compra/.test(err()), 'sin contrato u OC no pasa: «' + err() + '»');
enviar('form[data-form="won"]', { doc: 'OC 4500321', adjMensual: '', adjOneShot: '' });
ok(opp('o2').status === 'abierta' && /Indica lo adjudicado/.test(err()), 'sin monto adjudicado tampoco');
enviar('form[data-form="won"]', { adjMensual: '9500000', mesImpl: '' });
ok(opp('o2').status === 'abierta' && /mes de implementación/.test(err()), 'ni sin mes de implementación');
enviar('form[data-form="won"]', { adjMensual: '9.5', mesImpl: '2027-04' });
ok(opp('o2').status === 'abierta' && /en millones/.test(err()), 'si el monto parece escrito en millones, pregunta antes de guardar');
enviar('form[data-form="won"]', { adjMensual: '9500000', mgeAdj: '18', mesImpl: '2027-04' });
o = opp('o2');
ok(o.status === 'ganada' && o.stage === 'adjudicada' && o.prob === 100 && o.wonDoc === 'OC 4500321' && o.x.etapa === 'Booking' && o.x.adjMensual === 9500000 && o.x.mgeAdj === 0.18 && o.closeDate === E('todayIso'), 'con todo queda en Booking, con su respaldo y lo adjudicado');
ok(E(`tcv(byId(S.opps,'o2'))`) === 114000000, 'y vale el contrato adjudicado: 9,5 MM por 12 meses');
ok(o.history.some(h => h.to === 'adjudicada' && h.by === 'sN') && E(`S.tasks.some(t=>t.entityId==='o2'&&/Traspaso/.test(t.title))`), 'queda en el historial y crea la tarea de traspaso a operaciones');
soltar('o2', 'negociacion');
ok(opp('o2').status === 'abierta' && opp('o2').x.etapa === 'Forecast' && !opp('o2').wonDoc, 'si fue un error y no tiene facturas, puede salir de Booking');

console.log('5. No adjudicado y Desierto');
soltar('o1', 'noadj');
ok(!!modal().querySelector('form[data-form="lost"]') && opp('o1').status === 'abierta', 'soltarla en No adjudicado pide motivo y comentario');
enviar('form[data-form="lost"]', { reason: '', comment: 'El cliente eligió otra empresa' });
ok(opp('o1').status === 'abierta' && /motivo/.test(ultimoToast()), 'sin motivo no se cierra');
enviar('form[data-form="lost"]', { reason: 'Precio', comment: 'caro' });
ok(opp('o1').status === 'abierta', 'con un comentario que no explica nada tampoco');
enviar('form[data-form="lost"]', { reason: 'Precio', comment: 'Competidor ofertó 15 % menos', competidor: 'Otra empresa' });
o = opp('o1');
ok(o.status === 'perdida' && o.cierre === 'No adjudicado' && o.prob === 0 && o.x.etapa === 'No adjudicado' && o.x.motivoPerdida === 'Precio' && o.x.competidor === 'Otra empresa', 'con motivo y comentario queda cerrada, también en los campos de la planilla');
ok(!!doc.querySelector('[data-drop="noadj"] [data-id="o1"]'), 'y pasa a la columna No adjudicado');
soltar('o1', 'desierto');
ok(opp('o1').cierre === 'Desierto' && opp('o1').x.etapa === 'Desierto', 'se puede corregir a Desierto sin escribir todo de nuevo');
soltar('o1', 'negociacion');
ok(opp('o1').status === 'abierta' && opp('o1').stage === 'negociacion' && !opp('o1').lossReason && opp('o1').x.motivoPerdida === '', 'y se puede reabrir');

console.log('6. Nadie mueve lo que no puede editar');
como('eN1', [O('o6', 'eN1'), O('o7', 'eN2')]);
ok(!!doc.querySelector('[data-drag="o6"]') && !doc.querySelector('[data-drag="o7"]') && !doc.querySelector('.card[data-id="o7"] [data-action="moveMenu"]'), 'el ejecutivo arrastra la suya; la de otra persona (si llegara a verla) no tiene arrastre ni «Mover»');
E(`moveStage('o7','seguimiento')`);
ok(opp('o7').stage === 'oferta' && /fuera de tu alcance/.test(ultimoToast()), 'y forzar el cambio desde la consola no la mueve: «' + ultimoToast() + '»');
E(`openWon('o7')`); enviar('form[data-form="won"]', { date: E('todayIso'), doc: 'OC 1' });
ok(opp('o7').status === 'abierta', 'ni a Booking con el formulario');
E(`ACTIONS.lostOpp({id:'o7'})`); enviar('form[data-form="lost"]', { reason: 'Precio', comment: 'Intento de cerrar la ajena' });
ok(opp('o7').status === 'abierta', 'ni como perdida');
como('eS1', [O('o8', 'eS1'), O('o9', 'eN1')]);
ok(!!doc.querySelector('[data-drag="o8"]') && !doc.querySelector('[data-drag="o9"]'), 'otra subgerencia: lo mismo');
como('g1', [O('o10', 'eS1'), O('o11', 'eN2')]);
ok(!!doc.querySelector('[data-drag="o10"]') && !!doc.querySelector('[data-drag="o11"]'), 'la gerente mueve las de cualquier equipo');
soltar('o10', 'negociacion');
ok(opp('o10').stage === 'negociacion' && opp('o10').history[0].by === 'g1', 'y queda a su nombre en el historial');

console.log('7. En el celular');
w.innerWidth = 390; w.dispatchEvent(new w.Event('resize'));
E(`render()`);
ok(!!doc.querySelector('[data-drag="o11"] [data-action="moveMenu"]'), 'con pantalla angosta cada tarjeta sigue teniendo «Mover»');
ok(/usa «Mover»/.test(doc.querySelector('#view, main, body').textContent), 'y la pantalla explica que se puede arrastrar o usar «Mover»');

ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores.slice(0, 3).join(' | ') : ''));
console.log(f ? `\n${f} pruebas fallaron` : '\nTodas las pruebas del Kanban pasaron');
process.exit(f ? 1 : 0);
