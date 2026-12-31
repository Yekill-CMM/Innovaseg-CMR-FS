// Fase 1, puntos 5 y 6: exportar la planilla de Oportunidades 2027, metas por persona sumadas a la
// subgerencia y a la gerencia, y el selector de alcance. La parte de permisos usa lo que el servidor real
// (permisos.php) le manda a cada una de las 12 cuentas de la demo (vistas-demo.php): el archivo y las metas de cada
// persona salen solo de su alcance, y el selector nunca lo amplía.
// Uso: node funnel.test.js ../app/index.html
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const { JSDOM, VirtualConsole } = require('jsdom');
const HTML = fs.readFileSync(process.argv[2], 'utf8');
let f = 0; const ok = (c, m) => { console.log((c ? '  ✓ ' : '  ✗ ') + m); if (!c) f++; };
const errores = [];
function abrir() {
  const vc = new VirtualConsole(); vc.on('jsdomError', e => { if (!/fetch|api\.php|Network|Could not parse CSS|navigation/i.test(String(e.message))) errores.push(e.message); });
  const dom = new JSDOM(HTML, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc });
  const w = dom.window; w.DecompressionStream = DecompressionStream; w.Response = Response; w.Blob = Blob; w.TextDecoder = TextDecoder; w.TextEncoder = TextEncoder;
  w.eval(`window.__toasts=[];toast=m=>window.__toasts.push(m);`);
  return { w, E: s => w.eval(s), main: () => w.document.querySelector('#main').textContent.replace(/\s+/g, ' '), modal: () => w.document.querySelector('#modalLayer').textContent.replace(/\s+/g, ' ') };
}

(async () => {
  console.log('1. Exportar con las columnas de la planilla 2027');
  const A = abrir(), E = A.E;
  E(`S=cleanSeed();S.mode='real';S.users=[{id:'g1',name:'Marcela Ibarra',role:'gerente',equipo:''},{id:'eN1',name:'Paula Cifuentes',role:'ejecutivo',equipo:'Norte'}];S.currentUser='g1';
    S.companies.push({id:'cA',legalName:'Eólica Norte SpA',tradeName:'Eólica Norte',industry:'Energía',sites:[{id:'s1',name:'Parque Uno',city:'Calama'}]});
    const b={crm:true,ownerId:'eN1',contactIds:[],services:[],history:[],stageEnteredAt:'2026-10-01',createdAt:'2026-09-15',closeDate:'2027-01-31',companyId:'cA',status:'abierta'};
    const x={vertical:'Energía',tipoVenta:'Nueva',origen:'Interno',creada:'2026-09-15',cambioEtapa:'2026-10-01',mesCierre:'2027-01-01',mesImpl:'2027-03-01'};
    S.opps.push({...b,id:'o1',code:'OP-260915-01',name:'Guardias parque',stage:'oferta',prob:10,x:{...x,code:'CM-001',nombre:'Guardias parque',etapa:'Pipeline',sf:5000000,mgeCot:0.25}});
    S.opps.push({...b,id:'o2',code:'OP-260915-02',name:'CCTV & fase 2',stage:'adjudicada',status:'ganada',prob:100,wonAt:'2026-11-10',x:{...x,nombre:'CCTV & fase 2',etapa:'Booking',seOneShot:26000000,adjOneShot:25000000,mgeAdj:0.2}});
    S.opps.push({...b,id:'o3',code:'OP-260915-03',name:'En prospección',stage:'levantamiento',prob:30});
    S.opps.push({...b,crm:false,id:'o4',code:'OP-2026-0001',name:'Antigua',stage:'oferta',prob:50,fx:{id:'1'}});
    S.activities.push({id:'a1',entityType:'opp',entityId:'o1',companyId:'cA',type:'Reunión',date:'2026-11-02',userId:'eN1',desc:'Revisión de alcance',result:'Enviar propuesta'},{id:'a2',entityType:'opp',entityId:'o1',companyId:'cA',type:'Llamada',date:'2026-11-03',userId:'eN1',desc:'x'});`);
  const buf = Buffer.from(E(`Array.from(plXlsx([{nombre:'Oportunidades',cols:PL_COLS,filas:plFilas()},{nombre:'Reuniones',cols:PR_COLS,filas:plReuniones()}]))`));
  A.w.__buf = buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.byteLength);
  const [op, re] = await E(`(async()=>JSON.parse(JSON.stringify([await fxReadXlsx(window.__buf,/^Oportunidades$/),await fxReadXlsx(window.__buf,/^Reuniones$/)])))()`);
  const cel = (t, r, h) => t[r][t[0].indexOf(h)];
  ok(op.length === 3 && op[0].length === 54 && op[0][0] === 'ID' && op[0][25] === 'Aporte facturación 2027' && op[0][51] === 'Exclusividad vertical' && op[0].slice(52).join() === 'Código OP,Empresa', 'las 52 columnas de la planilla (A a AZ) en su orden, más el código OP y la empresa; solo las oportunidades con esos campos');
  ok(cel(op, 1, 'ID') === 'CM-001' && cel(op, 1, 'Generador') === 'Paula Cifuentes' && cel(op, 1, 'Código OP') === 'OP-260915-01', 'ID del Excel, generador y código OP');
  ok(cel(op, 1, 'Aporte facturación 2027') === 50000000 && cel(op, 1, 'Potencial ponderado') === 5000000 && cel(op, 2, 'Aporte adjudicado 2027') === 25000000, 'las columnas calculadas salen con su valor');
  ok(cel(op, 2, 'Cliente / oportunidad') === 'CCTV & fase 2', 'los signos especiales no rompen el archivo');
  ok(re.length === 2 && cel(re, 1, 'Temas tratados') === 'Revisión de alcance' && cel(re, 1, 'Acuerdos / compromisos') === 'Enviar propuesta' && cel(re, 1, 'ID oportunidad asociada') === 'CM-001', 'la hoja Reuniones trae las reuniones (no las llamadas) con la oportunidad asociada');
  const zipTxt = buf.toString('latin1');
  ok(/formatCode="dd\\-mm\\-yy"/.test(zipTxt) && /formatCode="mmm\\-yy"/.test(zipTxt) && /formatCode="0\.0%"/.test(zipTxt) && /<c r="J2" s="1"><v>\d{5}<\/v>/.test(zipTxt) && /<c r="L2" s="5"><v>\d{5}<\/v>/.test(zipTxt), 'fechas, meses, montos y porcentajes con los formatos de la planilla');
  ok(buf.readUInt32LE(0) === 0x04034b50 && buf.readUInt32LE(buf.length - 22) === 0x06054b50, 'archivo zip válido (.xlsx)');
  E(`location.hash='oportunidades';render();document.querySelector('[data-action=exportFunnel]').click()`);
  ok(/2 oportunidades y 1 reuniones de Toda la gerencia/.test(A.modal()) && A.w.document.querySelector('#modalLayer [data-action=dlFunnel]'), 'botón en Oportunidades: dice cuántas van y descarga el Excel');
  E(`closeModal()`);
  ok(E(`S.audit.some(a=>a.entity==='Exportación'&&a.field==='Planilla 2027')`), 'la exportación queda en la auditoría');
  E(`location.hash='reportes';UI.repTab='opps';render()`);
  ok(!!A.w.document.querySelector('#main [data-action=exportFunnel]'), 'también se exporta desde Reportes');

  console.log('2. Permisos: lo que recibe cada cuenta de la demo');
  const V = JSON.parse(execFileSync('php', [path.join(__dirname, 'vistas-demo.php'), path.join(__dirname, '../app')], { encoding: 'utf8' }));
  const EQ = { g1: '*', sN: 'Norte', sS: 'Sur' };
  const users = V.g1.users; const nombre = id => (users.find(u => u.id === id) || {}).name;
  const alcance = id => { if (id === 'ad') return []; const u = users.find(x => x.id === id); if (EQ[id] === '*') return users.map(x => x.id); if (u.role === 'subgerente') return users.filter(x => x.equipo === u.equipo).map(x => x.id); return [id]; };
  const B = abrir();
  const como = (id, alc) => B.E(`S=${JSON.stringify(V[id].data)};S.users=${JSON.stringify(V[id].users)};S.currentUser='${id}';UI.alcance=${JSON.stringify(alc || '')};S.mode='real';`);
  let mal = [];
  ok(!V.ad.data.opps && !V.ad.data.companies, 'al administrador no le llega ninguna oportunidad ni empresa'); delete V.ad;
  for (const id of Object.keys(V)) {
    como(id);
    const gen = new Set(B.E(`plFilas().map(r=>r[1])`)); const perm = new Set(alcance(id).map(nombre));
    const esperado = V.g1.data.opps.filter(o => alcance(id).includes(o.ownerId) && o.status !== 'postergada' && !['identificada', 'calificada', 'levantamiento'].includes(o.stage)).length;
    if ([...gen].some(g => !perm.has(g)) || B.E(`plFilas().length`) !== esperado) mal.push(id);
  }
  ok(!mal.length, 'el funnel exportado de cada una de las 11 cuentas comerciales trae exactamente las oportunidades de su alcance' + (mal.length ? ' (fallan: ' + mal.join(', ') + ')' : ''));
  como('eN1');
  ok(B.E(`JSON.stringify([...new Set(plFilas().map(r=>r[1]))])`) === '["Paula Cifuentes"]' && B.E(`alcanceOpts().length`) === 0, 'una ejecutiva exporta solo lo suyo y no tiene selector de alcance');
  como('eN1', 'u:eN2');
  ok(B.E(`plFilas().every(r=>r[1]==='Paula Cifuentes')`) && B.E(`alcanceVal()`) === '', 'una ejecutiva que fuerza el alcance de otra persona sigue viendo solo lo suyo');
  como('sN');
  const optsN = B.E(`alcanceOpts().map(x=>x[0])`);
  ok(optsN[0] === '' && optsN[1] === 'yo' && optsN.length === 6 && optsN.slice(2).every(k => ['u:eN1', 'u:eN2', 'u:eN3', 'u:eN4'].includes(k)), 'el subgerente elige entre su subgerencia completa, su cartera y cada ejecutivo de su equipo; nada del Sur ni la gerencia');
  como('sN', 'eq:Sur');
  ok(B.E(`alcanceVal()`) === '' && B.E(`plFilas().every(r=>${JSON.stringify(alcance('sN').map(nombre))}.includes(r[1]))`), 'el subgerente que fuerza el alcance de la otra subgerencia sigue en la suya');
  como('sN', 'u:eS1');
  ok(B.E(`alcanceVal()`) === '' && B.E(`mine(S.opps).every(o=>${JSON.stringify(alcance('sN'))}.includes(o.ownerId))`), 'ni pidiendo una persona de otra subgerencia');
  como('sN', 'yo');
  ok(B.E(`mine(S.opps).every(o=>o.ownerId==='sN')&&mine(S.opps).length>0`) && B.E(`plFilas().every(r=>r[1]==='Rodrigo Valdés')`), '«Mi cartera» del subgerente: solo sus oportunidades');
  como('sN', 'u:eN1');
  ok(B.E(`mine(S.opps).every(o=>o.ownerId==='eN1')&&mine(S.leads).every(l=>l.ownerId==='eN1')&&mine(S.tasks).every(t=>(t.ownerId||t.assigneeId)==='eN1')`), 'el subgerente mira a una ejecutiva: oportunidades, prospectos y tareas solo de ella');
  como('g1');
  const optsG = B.E(`alcanceOpts().map(x=>x[0])`);
  ok(optsG.slice(0, 3).join() === ',eq:Norte,eq:Sur' && optsG.length === 13 && !optsG.includes('u:g1') && !optsG.includes('u:ad'), 'el gerente elige toda la gerencia, cada subgerencia o cada una de las 10 personas con cartera');
  como('g1', 'eq:Sur');
  ok(B.E(`mine(S.opps).every(o=>${JSON.stringify(alcance('sS'))}.includes(o.ownerId))&&mine(S.opps).length===${V.sS.data.opps.length}`), 'el gerente con «Subgerencia Sur» ve lo mismo que la subgerente Sur');

  console.log('2b. Base de datos completa para la gerencia');
  const conBoton = Object.keys(V).filter(id => { como(id); B.E(`location.hash='reportes';UI.repTab='opps';render()`); return !!B.w.document.querySelector('[data-action=dlBase]'); }).sort();
  ok(conBoton.join() === 'g1', 'el botón aparece solo al gerente: ' + conBoton.join(', '));
  B.E(`window.__baja=null;fileSave=async(n,b)=>{window.__baja={n,b};return 'ok'}`);
  for (const id of ['sN', 'eN1']) { como(id); await B.E('dlBase()'); }
  ok(B.E('window.__baja===null'), 'forzarla desde otra cuenta no descarga nada');
  como('g1', 'u:eN1'); await B.E('dlBase()');
  const bb = Buffer.from(B.E('Array.from(window.__baja.b)')); B.w.__buf = bb.buffer.slice(bb.byteOffset, bb.byteOffset + bb.byteLength);
  const H = {}; for (const n of ['Personas', 'Empresas', 'Sitios', 'Contactos', 'Prospectos', 'Oportunidades', 'Cambios de etapa', 'Reuniones', 'Actividades', 'Tareas', 'Facturas']) { const t = await B.E(`fxReadXlsx(window.__buf,/^${n}$/).then(t=>JSON.parse(JSON.stringify(t)))`); H[n] = t.slice(1).map(r => Object.fromEntries(t[0].map((h, i) => [h, r[i]]))); H[n].cab = t[0]; }
  const D = V.g1.data;
  ok(H.Empresas.length === D.companies.length && H.Contactos.length === D.contacts.length && H.Prospectos.length === D.leads.length && H.Oportunidades.length === D.opps.length && H.Tareas.length === D.tasks.length && H.Facturas.length === D.invoices.length && H.Actividades.length === D.activities.length, 'trae todos los registros de cada tabla, aunque el selector esté en una sola persona');
  const idE = new Set(H.Empresas.map(e => e['ID empresa'])), idO = new Set(H.Oportunidades.map(o => o['ID oportunidad'])), idP = new Set(H.Personas.map(p => p['ID persona']));
  ok(H.Oportunidades.every(o => idE.has(o['ID empresa']) && idP.has(o['ID responsable'])) && H.Facturas.every(i => idO.has(i['ID oportunidad'])) && H.Contactos.every(k => idE.has(k['ID empresa'])), 'las hojas se relacionan por sus ID');
  ok(H.Oportunidades.every(o => Math.abs(o.Valor - B.E(`tcv(byId(S.opps,'${o['ID oportunidad']}'))`)) < 1) && H.Oportunidades.cab.includes('Aporte facturación 2027') && H.Oportunidades.cab.includes('Comisión proyectada'), 'las oportunidades llevan los campos y cálculos de la planilla');
  ok(Object.values(H).every(h => new Set(h.cab).size === h.cab.length), 'ninguna hoja repite un encabezado');
  ok(!/clave|totp|secreto|contraseñ|sesi[oó]n|usuario/i.test(Object.values(H).map(h => h.cab.join('|')).join('|')) && !H.Personas.some(p => /pcifuentes/.test(JSON.stringify(p))), 'no trae claves, segundos factores, sesiones ni usuarios de ingreso');
  ok(B.E(`S.audit.some(a=>a.field==='Base de datos completa'&&a.userId==='g1')`), 'queda en la auditoría quién la descargó');

  console.log('3. Metas por persona, subgerencia y gerencia');
  const META = { sN: 70000000, eN1: 35000000, eN2: 32000000, eN3: 30000000, eN4: 25000000, sS: 65000000, eS1: 33000000, eS2: 30000000, eS3: 28000000, eS4: 22000000 };
  const suma = ids => ids.reduce((t, id) => t + (META[id] || 0), 0);
  const norte = ['sN', 'eN1', 'eN2', 'eN3', 'eN4'], sur = ['sS', 'eS1', 'eS2', 'eS3', 'eS4'];
  como('eN1');
  let M = B.E(`JSON.parse(JSON.stringify(metasEquipo()))`);
  ok(M.length === 1 && M[0].lab === 'Paula Cifuentes' && M[0].mes === META.eN1 && B.E(`metaTarget()`) === META.eN1, 'la ejecutiva ve solo su meta');
  como('sN');
  M = B.E(`JSON.parse(JSON.stringify(metasEquipo()))`);
  ok(M.filter(r => r.tipo === 'persona').length === 5 && M[0].lab === 'Rodrigo Valdés' && M[0].sub && M.at(-1).tipo === 'subgerencia' && M.at(-1).mes === suma(norte) && !M.some(r => r.tipo === 'gerencia'), 'el subgerente ve las 5 metas de su subgerencia (la suya primero, con cartera propia) y el total de la subgerencia');
  ok(B.E(`metaTarget()`) === suma(norte) && M.at(-1).lm === M.filter(r => r.tipo === 'persona').reduce((t, r) => t + r.lm, 0) && M.at(-1).la === M.filter(r => r.tipo === 'persona').reduce((t, r) => t + r.la, 0), 'lo logrado de la subgerencia es la suma de lo logrado por cada persona');
  ok(Object.keys(V.sN.data.config.targets).sort().join() === norte.slice().sort().join(), 'el servidor solo le manda al subgerente las metas de su equipo');
  como('sN', 'u:eN2');
  ok(B.E(`metaTarget()`) === META.eN2 && B.E(`metasEquipo().length`) === 1, 'con una persona elegida, la meta es la de esa persona');
  como('g1');
  M = B.E(`JSON.parse(JSON.stringify(metasEquipo()))`);
  const sub = q => M.find(r => r.lab === 'Subgerencia ' + q) || {};
  ok(M.filter(r => r.tipo === 'persona').length === 10 && sub('Norte').mes === suma(norte) && sub('Sur').mes === suma(sur) && M.at(-1).tipo === 'gerencia' && M.at(-1).mes === suma(norte) + suma(sur), 'el gerente ve las 10 metas, el total de cada subgerencia y el de la gerencia');
  ok(M.at(-1).lm === sub('Norte').lm + sub('Sur').lm && M.at(-1).la === sub('Norte').la + sub('Sur').la && M.at(-1).la > 0 === B.E(`S.invoices.some(x=>invCounts(x)&&x.date.startsWith(todayIso.slice(0,4)))`), 'la gerencia suma lo logrado por las dos subgerencias');
  como('g1', 'eq:Norte');
  ok(B.E(`metaTarget()`) === suma(norte) && B.E(`metasEquipo().map(r=>r.lab).join()`).includes('Subgerencia Norte') && !B.E(`metasEquipo().map(r=>r.lab).join()`).includes('Sur'), 'el gerente con una subgerencia elegida ve sus metas y su total');
  // Meta del Excel de presupuesto: es de toda la gerencia; con una subgerencia elegida se usa la suma por persona
  const yr = B.E(`todayIso.slice(0,4)`);
  como('g1'); B.E(`S.config.metas={'${yr}':{venta:{SSFF:Array(12).fill(400000000)}}};S.config.metaBase='factura'`);
  ok(B.E(`metaMes(todayIso.slice(0,7))`) === 400000000, 'gerencia completa: la meta del mes es la del Excel de presupuesto');
  B.E(`UI.alcance='eq:Sur'`);
  ok(B.E(`metaMes(todayIso.slice(0,7))`) === suma(sur) && B.E(`metaYear(todayIso.slice(0,4))`) === suma(sur) * 12, 'con una subgerencia elegida, la meta es la suma de sus personas, no la del Excel');
  B.E(`UI.alcance=''`);

  console.log('4. Pantallas con el selector');
  for (const [id, alc] of [['g1', ''], ['g1', 'eq:Norte'], ['sN', ''], ['sN', 'u:eN1'], ['eN1', '']]) {
    como(id, alc);
    B.E(`location.hash='oportunidades';UI.oppView='kanban';render()`); const k = B.main(); const sel = !!B.w.document.querySelector('#main select[data-filter=alcance]');
    B.E(`UI.oppView='tabla';render()`); const t = B.main();
    B.E(`location.hash='reportes';UI.repTab='opps';render()`); const r = B.main();
    B.E(`UI.repTab='fact';render()`); B.E(`location.hash='prospectos';render()`); B.E(`location.hash='actividades';render()`); B.E(`location.hash='hoy';render()`);
    const lab = B.E(`alcanceLabel()`);
    ok(k.includes('Pipeline') && t.includes('Oportunidades') && r.includes('Metas por persona y equipo') && r.includes(lab) && sel === (id !== 'eN1'), `${id}${alc ? ' con «' + lab + '»' : ''}: Kanban, tabla y reportes con ${sel ? 'selector de alcance' : 'su cartera, sin selector'}`);
  }
  como('g1', 'eq:Sur'); B.E(`location.hash='oportunidades';UI.oppView='tabla';UI.oppStatus='';render()`);
  const enTabla = B.E(`[...document.querySelectorAll('#main tbody tr')].length`);
  ok(enTabla > 0 && !B.E(`document.querySelector('#main tbody').textContent`).includes('Paula Cifuentes') && B.E(`document.querySelector('#main tbody').textContent`).includes('Verónica Lagos'), 'la tabla de oportunidades del gerente con «Subgerencia Sur» no muestra a nadie del Norte');
  B.E(`document.querySelector('#main select[data-filter=alcance]').value='u:eN1';document.querySelector('#main select[data-filter=alcance]').dispatchEvent(new window.Event('change',{bubbles:true}))`);
  ok(B.E(`UI.alcance`) === 'u:eN1' && B.E(`mine(S.opps).every(o=>o.ownerId==='eN1')`), 'cambiar el selector cambia lo que se ve');

  ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores.slice(0, 3).join(' | ') : ''));
  console.log(f ? `\n${f} prueba(s) fallaron` : '\nTodas las pruebas pasaron'); process.exit(f ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
