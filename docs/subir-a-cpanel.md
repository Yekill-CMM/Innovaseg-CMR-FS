CRM FS - CÓMO SUBIRLO A crm.innovaseg.cl (cPANEL)
=================================================

El paquete trae dos carpetas y esta guía:

    crm.innovaseg.cl/    la raíz del subdominio, lo único que se ve desde internet:
                         la pantalla (index.html), un puente (api.php) y las
                         protecciones (.htaccess, .user.ini)
    crm-fs-privado/      la API, config.php, cuentas, permisos y la carpeta datos,
                         donde quedan las bases y los respaldos

Las dos quedan una al lado de la otra en tu carpeta de inicio (/home/<usuario>).
La privada no tiene dirección web: aunque alguien adivine un nombre de archivo,
no hay forma de llegar desde el navegador a la configuración, las cuentas o los
datos. No hace falta MySQL: el CRM guarda en SQLite, dentro de
crm-fs-privado/app/datos.


0. ANTES DE EMPEZAR
-------------------
- PHP 8.1 o superior: cPanel > MultiPHP Manager (o «Select PHP Version»).
  Si usas MultiPHP, fíjate que el subdominio crm.innovaseg.cl tenga la versión
  correcta; cada dominio puede tener la suya.
- Extensiones de PHP encendidas: pdo_sqlite, sqlite3, mbstring y zlib.
  En «Select PHP Version» > Extensions se marcan; en MultiPHP suelen venir
  activas. Si falta SQLite, el CRM avisa al entrar.
- El zip. Se arma desde el repositorio con:
      php herramientas/empaquetar-cpanel.php
  y queda en dist/. Para armarlo desde otra rama sin cambiarte:
      php herramientas/empaquetar-cpanel.php --ref=<rama>


1. CREAR EL SUBDOMINIO
----------------------
1. cPanel > Dominios (en cPanel antiguos, «Subdominios»).
2. Crear dominio: crm.innovaseg.cl
3. Desmarca «Compartir la raíz del documento» si aparece, y deja como raíz:
       /home/<usuario>/crm.innovaseg.cl
   (sin public_html delante). Es el nombre que trae el zip, así calzan solos.
4. cPanel > SSL/TLS Status > marca crm.innovaseg.cl > «Run AutoSSL».
   Espera a que salga el candado verde. Sin HTTPS no se puede entrar.
   Si el DNS de innovaseg.cl no está en este hosting, crea antes un registro A
   (o CNAME) para crm apuntando al servidor.

¿Tu cPanel dejó la raíz en /home/<usuario>/public_html/crm.innovaseg.cl y no
te deja cambiarla? Funciona igual: después de extraer, mueve el contenido de la
carpeta crm.innovaseg.cl del zip a esa ruta. El puente busca la carpeta privada
hasta cuatro niveles más arriba. También puedes armar el zip con esa ruta:
    php herramientas/empaquetar-cpanel.php --publico=public_html/crm.innovaseg.cl


2. SUBIR Y EXTRAER
------------------
1. cPanel > Administrador de archivos.
2. Entra a tu carpeta de inicio (/home/<usuario>), NO a public_html ni a la
   carpeta del subdominio.
3. Cargar > elige el zip. Cuando termine, clic derecho sobre el zip > Extraer.
   Si la carpeta crm.innovaseg.cl ya existía (vacía o con una página de
   cPanel), acepta sobrescribir.
4. Deben quedar:
       /home/<usuario>/crm.innovaseg.cl/       (index.html, api.php)
       /home/<usuario>/crm-fs-privado/         (app/, herramientas/)
5. Borra el zip del servidor, y en crm.innovaseg.cl cualquier archivo que no
   venga en el paquete (cgi-bin vacío puede quedar).
6. Los archivos que parten con punto (.htaccess, .user.ini) vienen ocultos.
   Para verlos: Configuración (arriba a la derecha) > «Mostrar archivos ocultos».


3. PERMISOS
-----------
Lo normal en cPanel ya sirve: carpetas 755 y archivos 644. Solo revisa que
crm-fs-privado/app/datos sea 750 o 755 (clic derecho > Cambiar permisos).
Nunca uses 777.


4. CONFIGURACIÓN
----------------
Abre crm-fs-privado/app/config.php con «Editar». Viene sin claves y funciona tal
cual. Lo que se puede ajustar:
- CRM_NOMBRE: el nombre que aparece en la aplicación de autenticación.
- CRM_SESION_HORAS y CRM_SESION_INACTIVA_HORAS: duración de la sesión.
- CRM_CLAVE_AGENTE: déjala vacía mientras no conectes un agente.

(Si el paquete es de la versión de una sola clave, sin cuentas por persona,
ahí está CRM_CLAVE: cámbiala por una de al menos 10 caracteres.)


5. PRIMER ACCESO: TU CUENTA DE ADMINISTRADOR
--------------------------------------------
El paquete no trae ninguna cuenta ni clave inicial, ni usuarios o datos de
prueba. La primera persona que entra crea al administrador:

1. Abre https://crm.innovaseg.cl. Sale «Entrar al CRM».
2. Escribe el usuario que quieras para el administrador (por ejemplo admin) y
   la clave inicial (al menos 10 caracteres). Esa clave queda como inicial
   común: con ella parten también las cuentas que crees después.
3. El CRM crea la cuenta, te pide elegir una clave propia (al menos 10
   caracteres, con letras y números) y luego activar el segundo factor con
   una aplicación de autenticación (Google Authenticator, Microsoft
   Authenticator o similar). Escanea el código QR (o escribe a mano la
   clave que sale debajo) y luego ingresa el código de 6 dígitos.
4. Listo. Desde que existe esa cuenta, el primer acceso queda cerrado: nadie más
   puede crear un administrador así. Queda anotado en
   crm-fs-privado/app/datos/instalacion.log.

OJO: mientras nadie haya entrado, cualquiera que abra la dirección podría ser
ese primer administrador. Haz el primer acceso apenas termines de subir. Si
vas a demorar, protege la carpeta del subdominio con cPanel > Privacidad de
directorios mientras tanto, y quita la protección al terminar.


6. DEJARLO ANDANDO
------------------
1. El CRM parte con una base nueva y vacía: sin empresas, contactos, prospectos
   ni oportunidades, y nunca muestra datos de ejemplo.
2. El administrador solo lleva las cuentas y no ve datos comerciales. Crea
   primero la cuenta del gerente: con ella se hace la carga inicial y, para
   traer una cartera existente, Configuración > «Restaurar respaldo».
3. En Usuarios y equipos crea las demás cuentas: nombre, usuario, rol
   y subgerencia. Cada una parte con la clave inicial común y la persona la
   cambia en su primer ingreso. Ahí mismo, «Clave inicial común» la cambia o la
   quita; sin ella, cada cuenta nueva recibe una clave temporal distinta.
   Crea también un segundo administrador: si uno pierde el celular, el otro le
   reinicia el acceso.


7. COMPRUEBA QUE QUEDÓ PROTEGIDO
--------------------------------
Desde el navegador, estas direcciones NO deben mostrar nada (403 o 404):
    https://crm.innovaseg.cl/.htaccess
    https://crm.innovaseg.cl/config.php
    https://crm.innovaseg.cl/datos/
    https://crm.innovaseg.cl/.user.ini
    https://www.innovaseg.cl/crm-fs-privado/
Y http://crm.innovaseg.cl (sin la s) debe saltar solo a https.


8. MANTENCIÓN
-------------
Desde la Terminal, en ~/crm-fs-privado:
    php herramientas/cuentas.php listar
    php herramientas/cuentas.php clave <usuario>             clave temporal nueva
    php herramientas/cuentas.php segundo-factor <usuario>    si perdió el celular

Sin Terminal (clave olvidada, cuenta bloqueada o «Usuario o clave incorrectos»
al entrar): crea en crm-fs-privado un archivo reiniciar-admin.txt
(Administrador de archivos > + Archivo), escribe adentro el usuario (o déjalo
vacío para «admin») y abre el CRM. Sale un aviso; en crm-fs-privado aparece
clave-admin.txt con una clave temporal nueva, la carpeta que el CRM está usando
y las cuentas que hay. Entra con esa clave y borra clave-admin.txt.
Si prefieres elegir tú la clave, escríbela en la segunda línea del archivo, bajo
el usuario: la cuenta parte con ella, te pide cambiarla al entrar y queda como
clave inicial común para las demás cuentas.

Respaldos: el CRM guarda uno por hora (últimos 3 días) y uno por día (último
mes) en crm-fs-privado/app/datos/historial. El administrador puede generar otro
o volver a uno anterior en Respaldos, sin abrirlos. Igual conviene bajar una copia de
crm-fs-privado/app/datos una vez al mes, o incluir la carpeta de inicio en los
respaldos de cPanel (Respaldo / JetBackup).


9. ACTUALIZAR A UNA VERSIÓN NUEVA
---------------------------------
Recomendado: automático desde GitHub. Cada vez que main cambia, GitHub corre
todas las pruebas y, si pasan, sube el programa por FTPS (FTP cifrado). Nunca
borra nada en el servidor ni toca crm-fs-privado/app/datos (cuentas, base,
respaldos); config.php y la base vacía se suben solo si el servidor no los
tiene. También se puede lanzar a mano: GitHub > Actions > «Publicar en
cPanel» > Run workflow.

Configurarlo (una sola vez, sin Terminal):
1. cPanel > Cuentas de FTP > Agregar cuenta FTP, dos veces:
     a) Inicio de sesión: crm-publico   Directorio: public_html/crm.innovaseg.cl
     b) Inicio de sesión: crm-privado   Directorio: crm-fs-privado
   Clave: usa el generador de cPanel. Cuota: ilimitada. Cada cuenta solo ve
   su carpeta: ninguna llega al resto del sitio, al correo ni a las otras
   páginas. cPanel les agrega «@innovaseg.cl» al usuario: ese nombre completo
   es el que va en GitHub.
2. Nombre del servidor FTP: en «Cuentas de FTP», junto a la cuenta,
   «Configurar cliente FTP» muestra el servidor. Usa el nombre del equipo del
   hosting (por ejemplo solu29.tuwebdns.net), que es el que tiene el
   certificado; con ftp.innovaseg.cl la conexión cifrada puede fallar.
3. En GitHub: repositorio > Settings > Secrets and variables > Actions >
   New repository secret. Crea estos cinco (las claves se pegan solo ahí,
   nunca en un chat ni en un archivo):
     FTP_SERVIDOR           el del paso 2
     FTP_USUARIO_PUBLICO    crm-publico@innovaseg.cl
     FTP_CLAVE_PUBLICO      su clave
     FTP_USUARIO_PRIVADO    crm-privado@innovaseg.cl
     FTP_CLAVE_PRIVADO      su clave
4. GitHub > Actions > «Publicar en cPanel» > Run workflow. Al terminar en
   verde, el programa quedó en el servidor; en un servidor vacío sigue con el
   punto 5 (primer acceso).
Si alguna vez quieres cortar el acceso, borra las cuentas FTP en cPanel: el
despliegue simplemente deja de funcionar.

Alternativa si tu cPanel tiene «Git Version Control» (este hosting no la tiene):
el archivo .cpanel.yml del repositorio despliega lo mismo desde cPanel.

Configurar Git Version Control (una sola vez):
1. Acceso al repositorio privado. Elige una:
   a) Clave SSH (más ordenada, pide la Terminal una vez):
        ssh-keygen -t ed25519 -f ~/.ssh/crm-fs -N ""
        cat ~/.ssh/crm-fs.pub
      En GitHub: repositorio > Settings > Deploy keys > Add deploy key, pega
      esa línea y deja SIN marcar «Allow write access». Luego en la Terminal:
        printf 'Host github.com\n  IdentityFile ~/.ssh/crm-fs\n' >> ~/.ssh/config
        ssh -T git@github.com        (responde «yes» la primera vez)
      URL para clonar: git@github.com:Yekill-CMM/Innovaseg-CMR-FS.git
   b) Token (sin Terminal): en GitHub > Settings > Developer settings >
      Fine-grained tokens, crea uno solo para este repositorio, con permiso
      «Contents: Read-only». URL para clonar:
        https://<token>@github.com/Yekill-CMM/Innovaseg-CMR-FS.git
      El token queda guardado en el servidor; si vence, se cambia en el mismo
      Git Version Control.
2. cPanel > Git Version Control > Create:
     Clone URL: la del paso 1
     Repository Path: /home/<usuario>/repositorios/innovaseg-cmr-fs
       (fuera de public_html)
     Repository Name: CRM FS
3. Manage > Basic Information: rama «main».

Cada actualización:
1. Baja una copia de crm-fs-privado/app/datos (por si acaso).
2. Git Version Control > Manage > Pull or Deploy > «Update from Remote».
3. «Deploy HEAD Commit». El archivo .cpanel.yml del repositorio copia el
   programa a public_html/crm.innovaseg.cl y a crm-fs-privado.
4. Recarga https://crm.innovaseg.cl.
Si el despliegue dice que hay cambios sin confirmar, alguien editó archivos
dentro de la carpeta del repositorio en el servidor: no se editan ahí.

La primera vez, en un servidor vacío, el despliegue también deja la base
vacía y config.php; sigue con el punto 5 (primer acceso).

Sin Git: arma el paquete de actualización y súbelo a mano.
    php herramientas/empaquetar-cpanel.php --actualizacion
No trae config.php ni nada de datos/. Súbelo a /home/<usuario>, extrae encima
(«sobrescribir») y mueve el contenido de crm.innovaseg.cl a la raíz del
subdominio si es otra.


SI ALGO FALLA
-------------
- Error 500 en toda la página: el hosting no acepta alguna línea del .htaccess.
  Revisa cPanel > Métricas > Errores; la línea culpable sale ahí.
- «No se encontró la carpeta privada del CRM»: crm-fs-privado no quedó en tu
  carpeta de inicio, junto a crm.innovaseg.cl. Muévela, o escribe su ruta en
  $CRM_PRIVADO del api.php de crm.innovaseg.cl.
- «La carpeta privada está dentro de la raíz web»: quedó dentro de la carpeta
  del subdominio o de public_html. Muévela a /home/<usuario>.
- Sale la página por defecto de cPanel o un listado vacío: la raíz del
  subdominio no es la carpeta donde extrajiste. Revísala en cPanel > Dominios.
- «Falta SQLite»: enciende pdo_sqlite y sqlite3 en «Select PHP Version».
- La página se recarga sin parar: pasa con Cloudflare en modo SSL «Flexible».
  Cámbialo a «Full».
