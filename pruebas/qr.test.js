// Código QR del segundo factor: se genera en el navegador y se lee con un lector independiente (jsQR).
// Se lee lo que de verdad queda en pantalla (el SVG del paso «activar»), no solo la matriz.
const fs=require('fs');const {JSDOM,VirtualConsole}=require('jsdom');const jsQR=require('jsqr');
const HTML=fs.readFileSync(process.argv[2],'utf8');let f=0;const ok=(c,m)=>{console.log((c?'  ✓ ':'  ✗ ')+m);if(!c)f++};
const pedidos=[];
const dom=new JSDOM(HTML,{runScripts:'dangerously',url:'http://localhost/',virtualConsole:new VirtualConsole(),beforeParse(w){w.fetch=u=>{pedidos.push(String(u));return new Promise(()=>{})}}});
const w=dom.window,E=s=>w.eval(s);
// Pinta los módulos del SVG a 4 px por módulo y lee la imagen
function leer(svg){
 const n=+svg.getAttribute('viewBox').split(' ')[2],k=4,L=n*k,px=new Uint8ClampedArray(L*L*4).fill(255);
 for(const [,x,y] of svg.querySelectorAll('path')[1].getAttribute('d').matchAll(/M(\d+) (\d+)h1v1h-1z/g))
  for(let j=0;j<k;j++)for(let i=0;i<k;i++){const p=((+y*k+j)*L+ +x*k+i)*4;px[p]=px[p+1]=px[p+2]=0}
 const r=jsQR(px,L,L);return r&&{texto:Buffer.from(r.binaryData).toString('utf8'),version:r.version};
}
const qr=t=>{const d=w.document.createElement('div');d.innerHTML=w.qrSvg(t);return d.querySelector('svg')};

console.log('1. Pantalla del segundo factor');
const SEC='JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',URI=`otpauth://totp/CRM%20FS%3Apcifuentes?secret=${SEC}&issuer=CRM%20FS&algorithm=SHA1&digits=6&period=30`;
const antes=pedidos.length;
w.pasoEntrada({paso:'activar',desafio:'d',nombre:'Paula Cifuentes',secreto:SEC,uri:URI});
const caja=w.document.querySelector('#modalLayer');const svg=caja.querySelector('[data-qr] svg');
ok(!!svg&&(leer(svg)||{}).texto===URI,'el QR en pantalla se lee y trae exactamente el enlace del servidor');
ok(caja.querySelector('[data-secreto]').textContent.replace(/ /g,'')===SEC&&!!caja.querySelector('a[href^="otpauth://"]'),'la clave escrita y el enlace siguen como alternativa');
ok(pedidos.length===antes&&!caja.querySelector('img,iframe,script')&&!/https?:/.test(caja.innerHTML),'la clave no sale del navegador: sin imágenes ni direcciones externas');
w.pasoEntrada({paso:'codigo',desafio:'d',nombre:'Paula Cifuentes'});
ok(!caja.querySelector('[data-qr],[data-secreto]'),'con el segundo factor ya activo no se muestra ni QR ni clave');
w.pasoEntrada({paso:'activar',desafio:'d',secreto:SEC,uri:'x'.repeat(3000)});
ok(!caja.querySelector('[data-qr]')&&!!caja.querySelector('[data-secreto]')&&!/QR/.test(caja.textContent),'si el enlace no cabe en un QR, queda la clave escrita');

console.log('2. Generador');
const largos=E('QR_EC').map((_,v)=>v).slice(1).map(v=>{ // mayor largo que cabe en cada versión
 let a=0,b=2400;while(a<b){const c=(a+b+1)>>1,m=w.qrMatriz('a'.repeat(c));if(m&&(m.length-17)/4<=v)a=c;else b=c-1}return a});
ok(largos[0]===14&&largos[9]===213&&largos[39]===2331,'capacidad según la norma (versiones 1, 10 y 40 con corrección M)');
let malos=[];largos.forEach((n,i)=>{const t=Array.from({length:n},(_,k)=>String.fromCharCode(33+(k*7+i*13)%94)).join('');const r=leer(qr(t));if(!r||r.texto!==t||r.version!==i+1)malos.push(i+1)});
ok(!malos.length,'las 40 versiones se leen completas'+(malos.length?': fallan '+malos.join(', '):''));
malos=[];for(let i=0;i<150;i++){let s='';for(let k=0;k<32;k++)s+='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[Math.floor(Math.random()*32)];const t=URI.replace(SEC,s);const r=leer(qr(t));if(!r||r.texto!==t)malos.push(t)}
ok(!malos.length,'150 claves al azar se leen todas'+(malos.length?': falla '+malos[0]:''));
ok((leer(qr('Señal ñandú € 漢'))||{}).texto==='Señal ñandú € 漢','acentos y otros caracteres');

console.log(f?`\n${f} pruebas fallaron`:'\nTodo en orden');process.exit(f?1:0);
