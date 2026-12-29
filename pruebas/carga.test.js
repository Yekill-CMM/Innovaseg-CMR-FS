// Carga inicial desde el Excel de Oportunidades 2027: una sola vez por persona y solo el administrador. El Excel de esta
// prueba se arma aquí, con la estructura del real y datos inventados. Deja en /tmp lo que se guardaría, para carga.test.php.
// Uso: node carga.test.js ../app/index.html
const fs = require('fs'), path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');
const vc = new VirtualConsole(); const errores = [];
vc.on('jsdomError', e => { if (!/fetch|api\.php|Network|Could not parse CSS/i.test(String(e.message))) errores.push(e.message); });
const dom = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/', virtualConsole: vc });
const w = dom.window, doc = w.document, E = s => w.eval(s);
Object.assign(w, { DecompressionStream, Response, Blob, TextDecoder, TextEncoder });
let f = 0; const ok = (c, m) => { console.log((c ? '  ✓ ' : '  ✗ ') + m); if (!c) f++; };
const J = s => JSON.parse(E(`JSON.stringify(${s})`));
const toast = () => E('window.__toasts[window.__toasts.length-1]||""'), modal = () => doc.querySelector('#modalLayer');
E(`window.__toasts=[];toast=m=>window.__toasts.push(m);
 // Libro con la forma del real: Generador en la fila 3, encabezados en la 6 y datos desde la 7
 window.__libro=(gen,opps,reus,cambio)=>{const T=(cols,calc,filas)=>{const all=cols.concat(calc||[]).sort((a,b)=>X27_COLIX(a[0])-X27_COLIX(b[0])),tipo=t=>t==='num'||t==='pct'?t:'txt';
   const ser=(v,t)=>(t==='fecha'||t==='mes')&&v?xlsSerial(v):v??'';const h=all.map(c=>c[1]);if(cambio)h[2]=cambio;
   const F=[[],['Generador','',gen],[],[],h,...filas.map(x=>all.map(c=>ser(typeof c[2]==='string'?x[c[2]]:'',c[3])))];return{cols:all.map((c,i)=>[c[0],i?'':'PLANILLA','num']),filas:F}};
  const Li=[['Vertical','','Etapa','','','Tipo de venta','KAM','Motivo','','Servicio','MgE','','Clave','%','MgE','Cuotas','','Origen','','Vertical','Objetivo','Exclusiva','','Modalidad','Motivo','Estado','Comercial'],
   ['Energía','','Pipeline','','','Nueva','Paula Cifuentes','Precio','','SSFF Guardias',0.1,'','SF|Interno|Nueva',0.1,0.1,1,'','Interno','','Energía','Sí','','','Presencial','Prospección','Pendiente','Prospección'],
   ['Minería','','Upside','','','Renovación','','Plazo','','SSEE Monitoreo',0.25,'','','','','','','Externo','','Minería','No','Paula Cifuentes','','Virtual','Otro','Cumplido','']];
  const A=plXlsx([{nombre:'Oportunidades',...T(X27_OPP,X27_CALC.map(c=>[c[0],c[1]]),opps)},{nombre:'Reuniones',...T(X27_REU,[['B','Generador'],['W','Mes'],['X','Semana'],['Y','Comercial']],reus)},{nombre:'Listas',cols:Li[0].map((_,i)=>[xlsCol(i),'','txt']),filas:Li}]);
  return{name:'Oportunidades 2027.xlsx',arrayBuffer:async()=>A.buffer.slice(A.byteOffset,A.byteOffset+A.byteLength)}};
 window.__opps=[{code:'CM-001',nombre:'PC-261001-01-SOLAR UNO (GUARDIAS PARQUE)',vertical:'Energía',tipoVenta:'Nueva',origen:'Interno',etapa:'Pipeline',creada:'2026-10-01',cambioEtapa:'2026-10-01',mesCierre:'2027-02-01',mesImpl:'2027-04-01',sf:12000000.5,mgeCot:0.125},
  {code:'CM-002',nombre:'PC-261001-02-SOLAR UNO (CCTV)',vertical:'Energía',etapa:'Upside',creada:'2026-10-01',cambioEtapa:'2026-11-01',mesCierre:'2027-01-01',mesImpl:'2027-02-01',seOneShot:40000000,obs:'Presale (SSEE): PRE-1 | algo'},
  {code:'CM-003',nombre:'MINERA DOS',vertical:'Minería',etapa:'Booking',creada:'2026-08-01',cambioEtapa:'2026-11-10',mesCierre:'2026-11-01',mesImpl:'2027-01-01',seMonitoreo:3000000,adjMensual:2900000,mgeAdj:0.2,duracion:24},
  {code:'CM-004',nombre:'MINERA DOS (RONDAS)',vertical:'Minería',etapa:'Desierto',creada:'2026-08-01',cambioEtapa:'2026-09-10',sf:5000000,motivoPerdida:''}];
 window.__reus=[{rid:'R-001',fecha:'2026-11-05',cliente:'SOLAR UNO',modalidad:'Virtual',motivo:'Negociación',conQuien:'Ana Pérez',temas:'Alcance',acuerdos:'Enviar oferta',oppCode:'CM-001'},{rid:'R-002',fecha:'2026-11-06',cliente:'CLIENTE TRES',modalidad:'Presencial',temas:'Presentación',sitio:' '}];
 S=cleanSeed();S.mode='real';S.config.auto.on=0;S.users=[{id:'ad',name:'Admin Sistema',role:'admin',admin:true,equipo:''},{id:'eN1',name:'Paula Cifuentes',role:'ejecutivo',equipo:'Norte'},{id:'eN2',name:'Tomás Vergara',role:'ejecutivo',equipo:'Norte'}];S.currentUser='ad';
 S.companies=[{id:'cM',legalName:'Minera Dos S.A.',tradeName:'Minera Dos',industry:'Minería',sites:[],createdBy:'eN2'}];location.hash='config';render();`);
const subir = (gen, o, r, x) => E(`cargaImportar(__libro(${JSON.stringify(gen)},${o || '__opps'},${r || '__reus'},${JSON.stringify(x || '')}))`);
const enviar = () => modal().querySelector('form').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));

(async () => {
  console.log('1. Quién y qué se puede cargar');
  ok(!!doc.querySelector('[data-sec="carga"] input[data-carga]') && /una vez/.test(doc.querySelector('[data-sec="carga"]').textContent), 'Configuración muestra la carga inicial al administrador');
  E(`S.currentUser='eN1';render()`); await subir('Paula Cifuentes');
  ok(!doc.querySelector('[data-carga]') && /administrador/.test(toast()) && !modal().textContent, 'un ejecutivo no la ve ni puede forzarla');
  E(`S.currentUser='ad';S.mode='demo';render()`); await subir('Paula Cifuentes');
  ok(/datos de ejemplo/.test(toast()) && !modal().textContent, 'no se carga sobre los datos de ejemplo'); E(`S.mode='real'`);
  await subir('Paula Cifuentes', '', '', 'Otra cosa');
  ok(/no calzan los encabezados/.test(toast()) && !modal().textContent, 'si cambiaron los encabezados, avisa cuáles: «' + toast().slice(0, 90) + '…»');
  await subir('Paula Cifuentes', `__opps.concat([{code:'CM-001',nombre:'Repetida',etapa:'Pipeline'},{code:'CM-009',nombre:'Rara',etapa:'Postergada'}])`);
  ok(/ID CM-001 está repetido/.test(modal().textContent) && /«Postergada» no existe/.test(modal().textContent) && modal().querySelector('[type=submit]').disabled, 'con ID repetidos o etapas que no existen no deja cargar y dice qué corregir');

  console.log('2. Vista previa y carga');
  const antes = J('S'); await subir('PAULA CIFUENTES');
  ok(modal().querySelector('[name=persona]').value === 'eN1' && !modal().querySelector('[type=submit]').disabled && /Oportunidades4/.test(modal().textContent) && /2 nuevas/.test(modal().textContent), 'reconoce a la persona por el Generador y muestra 4 oportunidades y las 2 empresas que va a crear');
  ok(E('S.opps.length') === 0, 'la vista previa no crea nada');
  enviar();
  const S = J('S'), o = id => S.opps.find(x => x.x.code === id);
  ok(S.opps.length === 4 && S.opps.every(x => x.ownerId === 'eN1' && /^OP-\d{6}-\d{2}$/.test(x.code) && x.carga && x.crm) && new Set(S.opps.map(x => x.code)).size === 4, 'crea las 4 a nombre de Paula, con código OP y su ID del Excel');
  ok(o('CM-001').x.sf === 12000000.5 && o('CM-001').x.mgeCot === 0.125 && o('CM-001').x.mesImpl === '2027-04-01' && o('CM-001').name === 'GUARDIAS PARQUE' && o('CM-001').x.nombre === 'PC-261001-01-SOLAR UNO (GUARDIAS PARQUE)', 'los campos quedan iguales a los del Excel');
  ok(o('CM-001').stage === 'oferta' && o('CM-002').stage === 'seguimiento' && o('CM-003').status === 'ganada' && o('CM-003').wonAt === '2026-11-10' && o('CM-004').status === 'perdida' && o('CM-004').cierre === 'Desierto', 'cada una en su etapa');
  ok(S.companies.length === 3 && o('CM-001').companyId === o('CM-002').companyId && o('CM-003').companyId === 'cM' && o('CM-004').companyId === 'cM', 'agrupa por empresa y usa la que ya existía');
  const [r1, r2] = S.activities;
  ok(S.activities.length === 2 && r1.type === 'Videollamada' && r1.entityId === o('CM-001').id && r1.userId === 'eN1' && r1.r27.conQuien === 'Ana Pérez' && r1.result === 'Enviar oferta' && r2.entityType === 'company' && !(r2.r27 || {}).sitio, 'las reuniones quedan ligadas a su oportunidad o a su empresa');
  ok(S.config.listas27.mge['SSEE Monitoreo'] === 0.25 && S.config.listas27.exclusiva['Minería'] === 'Paula Cifuentes' && S.config.listas27.comision['SF|Interno|Nueva'][0] === 0.1, 'toma las listas, márgenes y comisiones');
  ok(E(`idleDays(S.opps[0])`) === 0, 'los días sin gestión parten desde la carga');
  fs.writeFileSync(path.join(require('os').tmpdir(), 'crm-carga.json'), JSON.stringify({ antes, despues: S }));

  console.log('3. Una sola vez');
  ok(/Hecha/.test(doc.querySelector('[data-sec="carga"]').textContent), 'Configuración la muestra como hecha');
  await subir('Paula Cifuentes');
  ok(/ya se le hizo la carga inicial/.test(modal().textContent) && modal().querySelector('[type=submit]').disabled, 'una segunda carga queda bloqueada');
  enviar(); ok(E('S.opps.length') === 4, 'aunque se fuerce el envío');
  const sel = modal().querySelector('[name=persona]'); sel.value = 'eN2'; sel.dispatchEvent(new w.Event('change', { bubbles: true }));
  ok(!modal().querySelector('[type=submit]').disabled, 'a otra persona sí se le puede cargar la suya');
  E('closeModal()');
  ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores.slice(0, 3).join(' | ') : ''));
  console.log(f ? `\n${f} pruebas fallaron` : '\nTodas las pruebas de la carga inicial pasaron');
  process.exit(f ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
