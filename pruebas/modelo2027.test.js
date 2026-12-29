// Campos y fórmulas de la planilla de Oportunidades 2027 (o.x, calc27), paso de las oportunidades antiguas a esos campos,
// campos de la hoja Reuniones y scoring base del SEIA. Datos y tasas inventados.
// Uso: node modelo2027.test.js ../app/index.html
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const { JSDOM, VirtualConsole } = require('jsdom');
const vc = new VirtualConsole(); const errores = [];
vc.on('jsdomError', e => { if (!/fetch|api\.php|Network|Could not parse CSS/i.test(String(e.message))) errores.push(e.message); });
const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc });
const w = dom.window, doc = w.document, E = s => w.eval(s);
let f = 0; const ok = (c, m) => { console.log((c ? '  ✓ ' : '  ✗ ') + m); if (!c) f++; };
const J = s => JSON.parse(E(`JSON.stringify(${s})`));
E(`window.__toasts=[];toast=m=>window.__toasts.push(m);S=cleanSeed();S.mode='real';S.config.auto.on=0;`);
const L = `({...LISTAS27_BASE,mge:{'SSFF Guardias':0.1,'SSEE Monitoreo':0.3,'SSEE One Shot':0.2},comision:{'SF|Interno|Nueva':[0.1,0.1,1],'OS|Interno|Nueva':[0.01,0.2,1]},objetivo:{'Energía':'Sí'},exclusiva:{'Minería':'Paula Cifuentes'}})`;
const c = (x, gen = 'Paula Cifuentes') => J(`calc27(${JSON.stringify(x)},${L},'${gen}','2027-06-30')`);

console.log('1. Fórmulas de la planilla');
ok(E('X27_OPP.length+X27_CALC.length') === 52 && new Set(J('X27_OPP.map(c=>c[0]).concat(X27_CALC.map(c=>c[0]))')).size === 52, '52 columnas, de A a AZ, sin repetir');
let r = c({ nombre: 'A', etapa: 'Forecast', vertical: 'Energía', sf: 1000000, seMonitoreo: 500000, seOneShot: 3000000, mesImpl: '2027-04-01', mesCierre: '2027-03-01' });
ok(r.W === 1500000 && r.X === 21000000 && r.Y === 9 && r.Z === 16500000, 'mensual 1,5 MM, contrato 21 MM, 9 meses de facturación y aporte 2027 de 16,5 MM');
ok(r.prob === 0.7 && Math.round(r.AC) === 11550000, 'potencial ponderado con el 70 % de Forecast');
ok(Math.round(r.AB) === Math.round((100000 + 150000) * 9 + 600000), 'sin MgE cotizado, el margen usa el estándar de cada servicio');
ok(r.AY === 'Sí' && r.AZ === '' && c({ vertical: 'Minería' }, 'Tomás Vergara').AZ === 'Exclusiva de Paula Cifuentes', 'vertical objetivo y exclusividad');
ok(c({ sf: 1, mesImpl: '2026-11-01' }).Y === 12 && c({ sf: 1, mesImpl: '2028-01-01' }).Y === 0 && c({ sf: 1 }).Y === 0 && c({ seOneShot: 5, mesImpl: '2026-11-01' }).Z === 0, 'implementada antes de 2027: 12 meses; después o sin fecha: 0; un One Shot de otro año no aporta');
r = c({ nombre: 'B', etapa: 'Booking', origen: 'Interno', tipoVenta: 'Adicional', sf: 2000000, adjMensual: 1800000, adjOneShot: 1000000, mgeAdj: 0.05, mesImpl: '2027-01-01', mesCierre: '2027-01-01', duracion: 12, linkPricing: 'x', fechaPropuesta: '2026-12-01' });
ok(r.AH === 22600000 && Math.round(r.AJ) === Math.round(0.9 * 2000000 * 0.1 * 0.05 / 0.1 + 1000000 * 0.01 * 0.05 / 0.2) && r.AW === '' && /^OK/.test(r.AK), 'Booking: aporte adjudicado y comisión proyectada en proporción al margen');
ok(J(`falta27({ownerId:'u1',x:{nombre:'C',etapa:'Upside'}})`).join() === 'Mes implementación,Mes cierre,Link pricing,Fecha propuesta' && J(`falta27({x:{nombre:'C',etapa:'Desierto'}})`).join() === 'Motivo pérdida', '«Faltan datos» depende de la etapa');

console.log('2. El servidor calcula lo mismo');
const val = (i, m) => (i * 7919) % m, et = ['Pipeline', 'Upside', 'Forecast', 'Adjudicado', 'Booking', 'No adjudicado', 'Desierto', ''];
const casos = []; for (let i = 0; i < 200; i++) { const n = k => val(i + k, 5) === 0 ? '' : val(i + k, 97) * 12345;
  casos.push({ nombre: i % 11 ? 'N' + i : '', etapa: et[i % 8], sf: n(1), siGuardias: n(2), siProyecto: n(3), siMonitoreo: n(4), siMant: n(5), seProyecto: n(6), seMonitoreo: n(7), seMant: n(8), seOneShot: n(9), adjMensual: n(10), adjOneShot: n(11),
    mgeAdj: i % 3 ? 0.1 : '', origen: i % 4 ? 'Interno' : '', mesImpl: i % 6 ? `202${6 + i % 3}-${String(1 + i % 12).padStart(2, '0')}-01` : '', mesCierre: i % 5 ? `2027-${String(1 + (i * 5) % 12).padStart(2, '0')}-01` : '', motivoPerdida: i % 2 ? 'Precio' : '', linkPricing: i % 2 ? 'x' : '', fechaPropuesta: i % 3 ? '2027-01-05' : '' }); }
const api = fs.readFileSync(path.join(__dirname, '../app/api.php'), 'utf8'), fn = api.slice(api.indexOf('function x27Calc('), api.indexOf('function mailDe('));
const php = JSON.parse(execFileSync('php', ['-r', fn + 'echo json_encode(array_map("x27Calc", json_decode(stream_get_contents(STDIN))));'], { input: JSON.stringify(casos), encoding: 'utf8' }));
const js = J(`${JSON.stringify(casos)}.map(x=>calc27(x))`);
const dif = casos.filter((_, i) => ['W', 'X', 'Y', 'Z', 'AC', 'AH'].some(k => Math.abs(php[i][k] - js[i][k]) > 0.01) || php[i].AW !== js[i].AW || String(php[i].prob) !== String(js[i].prob));
ok(!dif.length, '200 casos: la pantalla y el resumen del agente dan los mismos montos y «Faltan datos»' + (dif.length ? ' (fallan ' + dif.length + ')' : ''));

console.log('3. Las oportunidades que ya estaban pasan a los campos de la planilla');
E(`S.companies.push({id:'cA',legalName:'Solar Uno SpA',tradeName:'Solar Uno',industry:'Energía',sites:[{id:'s1',name:'Parque Uno',city:'Calama',address:'Ruta 1'}]});
 const b={companyId:'cA',ownerId:'u1',crm:true,currency:'CLP',contactIds:[],services:[],history:[],createdAt:'2026-10-01',stageEnteredAt:'2026-10-05',closeDate:'2027-02-15',status:'abierta'};
 S.opps=[{...b,id:'o1',code:'OP-261001-01',name:'Integral',stage:'negociacion',prob:80,tipo:'Seg. Integral',montos:{fis:9000000,ele:2000000,hab:15000000,one:0},primeraFact:'2027-03',oneTime:15000000,monthly:11000000,term:24},
  {...b,id:'o2',code:'OP-261001-02',name:'Pausada',stage:'oferta',prob:50,status:'postergada',nextAction:'Retomar',nextActionDate:'2027-03-01',tipo:'One Shot',montos:{fis:0,ele:0,hab:0,one:4000000}},
  {...b,id:'o3',code:'OP-261001-03',name:'Perdida',stage:'seguimiento',status:'perdida',prob:0,lossReason:'Precio',monthly:100,currency:'UF',term:12,tipo:'Seg. Física'},
  {...b,id:'o4',code:'CM-261001-01',name:'Del Excel antiguo',crm:false,stage:'oferta',prob:50,fx:{id:'1',proj:5}}];migrate()`);
let o = J('S.opps');
ok(o[0].x.sf === 9000000 && o[0].x.seProyecto === 2000000 && o[0].x.chabCuota === 15000000 && o[0].x.chabCuotas === 1 && o[0].x.mesImpl === '2027-03-01' && o[0].x.duracion === 24 && o[0].x.etapa === 'Forecast' && o[0].prob === 70 && !('montos' in o[0]), 'física, electrónica, habilitación (CHAB), primera facturación y plazo quedan en su columna');
ok(o[1].status === 'abierta' && o[1].stage === 'seguimiento' && o[1].x.etapa === 'Upside' && o[1].nextActionDate === '2027-03-01', '«Postergada» vuelve a Upside y conserva la fecha en que se retoma');
ok(o[2].cierre === 'No adjudicado' && o[2].x.etapa === 'No adjudicado' && o[2].x.sf === E('Math.round(toCLP(100,"UF"))'), 'una perdida queda como No adjudicado, con los montos en pesos');
ok(!o[3].x && o[3].fx, 'lo importado con el formato antiguo no se toca');
E('migrate()'); ok(JSON.stringify(J('S.opps')) === JSON.stringify(o), 'repetirlo no cambia nada');

console.log('4. Reuniones con los campos de la hoja Reuniones');
const pon = (n, v) => { const el = doc.querySelector(`#modalLayer [name="${n}"]`); el.value = v; for (const t of ['input', 'change']) el.dispatchEvent(new w.Event(t, { bubbles: true })); };
const enviar = () => doc.querySelector('#modalLayer form').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
E(`S.contacts.push({id:'k1',companyId:'cA',firstName:'Ana',lastName:'Pérez',position:'Jefa de Operación',email:'ana@solaruno.example',phone:'+56 9 1111 2222'});S.opps[0].contactIds=['k1'];location.hash='hoy';render();ACTIONS.quick({ent:'opp:o1'})`);
ok(doc.querySelector('#modalLayer [data-reu27]').hidden, 'en una llamada no se piden');
pon('type', 'Reunión');
ok(!doc.querySelector('#modalLayer [data-reu27]').hidden && doc.querySelector('[name=r27_conQuien]').value === 'Ana Pérez' && doc.querySelector('[name=r27_comuna]').value === 'Calama' && doc.querySelector('[name=r27_motivo]').value === 'Negociación', 'al elegir Reunión aparecen, llenos con el contacto, el sitio y la etapa');
pon('r27_motivo', 'Presentación de propuesta'); pon('desc', 'Revisión de la oferta'); enviar();
let a = J(`S.activities.filter(x=>x.entityId==='o1').pop()`);
ok(a.type === 'Reunión' && JSON.stringify(a.r27) === '{"motivo":"Presentación de propuesta"}', 'se guarda solo lo que la persona cambió');
ok(J(`reuValores(S.activities.find(x=>x.id==='${a.id}'))`).oppCode === 'OP-261001-01', 'y la planilla sale completa, con la oportunidad asociada');

console.log('5. Scoring base de los proyectos del SEIA');
E(`S.leads=[{id:'l1',code:'PR-1',stage:'Identificado',companyId:'cA',ownerId:'u1',vars:{}},{id:'l2',code:'PR-2',stage:'Contactado',companyId:'cA',ownerId:'u1',vars:{}}]`);
ok(E(`scoreSeia(S.leads[0],{source:'SEIA'})`) === true && E(`Object.keys(S.leads[0].vars).length`) === 10 && E(`score(S.leads[0]).total`) > 0, 'un prospecto Identificado que viene del SEIA parte con puntaje');
ok(E(`scoreSeia(S.leads[0],{source:'SEIA'})`) === false && E(`scoreSeia(S.leads[1],{source:'SEIA'})`) === false && E(`scoreSeia({stage:'Identificado',vars:{}},{source:'LinkedIn'})`) === false, 'no pisa lo ya llenado, ni toca otras etapas u orígenes');

ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores.slice(0, 3).join(' | ') : ''));
console.log(f ? `\n${f} pruebas fallaron` : '\nTodas las pruebas del modelo 2027 pasaron');
process.exit(f ? 1 : 0);
