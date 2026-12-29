// Pantalla del paquete para cPanel: el index.html empaquetado no muestra la cartera de ejemplo.
// Uso: node empaquetado-pantalla.test.js <index.html empaquetado> <index.html original>
const fs=require('fs');const {JSDOM,VirtualConsole}=require('jsdom');
let f=0;const ok=(c,m)=>{console.log((c?'  ✓ ':'  ✗ ')+m);if(!c)f++};
const EJEMPLOS=['Solar Andes','Cordillera Norte','Pacífico Sur','LogiCentro','Andrea Rojas','Felipe Soto','Parque FV Taltal'];
function abrir(ruta){
  const vc=new VirtualConsole();const errores=[];vc.on('jsdomError',e=>{if(!/fetch|api\.php|Network|Could not parse CSS/i.test(String(e.message)))errores.push(e.message)});
  const dom=new JSDOM(fs.readFileSync(ruta,'utf8'),{runScripts:'dangerously',pretendToBeVisual:true,url:'http://localhost/',virtualConsole:vc});
  return {w:dom.window,E:s=>dom.window.eval(s),errores};
}
const texto=w=>[...w.document.body.children].filter(e=>e.tagName!=='SCRIPT').map(e=>e.textContent).join(' ');
// Control: el original sí trae la cartera de ejemplo (si no, la prueba no probaría nada)
const o=abrir(process.argv[3]);
ok(o.E('S.companies.length')>0&&EJEMPLOS.some(n=>texto(o.w).includes(n)||JSON.stringify(o.E('S')).includes(n)),'control: el index.html original arranca con la cartera de ejemplo');
const {w,E,errores}=abrir(process.argv[2]);
ok(E('S.companies.length')===0&&E('S.contacts.length')===0&&E('S.opps.length')===0&&E('S.leads.length')===0,'el empaquetado arranca sin empresas, contactos, oportunidades ni prospectos');
let visto='';
for(const h of ['hoy','empresas','contactos','prospectos','oportunidades','tareas','planes','reportes','config']){E(`location.hash='${h}';try{render()}catch(e){}`);visto+=' '+texto(w)}
const aparecen=EJEMPLOS.filter(n=>visto.includes(n));
ok(!aparecen.length,'ninguna pantalla muestra datos de ejemplo'+(aparecen.length?': '+aparecen.join(', '):''));
E('S=seed();applyAjustes()');
ok(E('S.companies.length')===0,'«Restaurar datos de ejemplo» tampoco trae la cartera inventada');
ok(!errores.length,'sin errores de JavaScript'+(errores.length?': '+errores.join(' | '):''));
process.exit(f?1:0);
