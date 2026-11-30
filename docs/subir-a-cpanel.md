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


5. PRIMERA CUENTA (ADMINISTRADOR)
---------------------------------
Si el zip se armó con --admin, la cuenta ya viene creada: salta al punto 6 y
entra con el usuario y la clave inicial que mostró el script (también quedan en
el archivo -CLAVE-ADMIN.txt junto al zip; ese archivo no se sube al servidor).
    php herramientas/empaquetar-cpanel.php --admin=admin --admin-nombre="Nombre Apellido"
Un zip con --admin trae datos/cuentas.db: úsalo solo para instalar desde cero,
nunca para actualizar, porque reemplazaría todas las cuentas.

Si el zip no trae la cuenta, créala en el servidor. Sin Terminal: crea un archivo
vacío crm-fs-privado/reiniciar-admin.txt y abre el CRM (ver punto 8); si la
cuenta admin no existe, se crea y su clave queda en crm-fs-privado/clave-admin.txt.
Con la Terminal de cPanel (Avanzado > Terminal):

    cd ~/crm-fs-privado
    php herramientas/cuentas.php crear-admin admin "Nombre Apellido"

Muestra una clave temporal UNA sola vez: cópiala.

Si el comando php de la terminal es de otra versión, usa la ruta completa, por
ejemplo /opt/cpanel/ea-php82/root/usr/bin/php (cambia 82 por tu versión).

¿Tu hosting no tiene Terminal? Usa una tarea cron de una sola vez:
1. cPanel > Trabajos de cron > «Una vez por minuto».
2. Comando:
     cd ~/crm-fs-privado && php herramientas/cuentas.php crear-admin admin "Nombre Apellido" > ~/crm-fs-privado/clave-admin.txt 2>&1
3. Espera un par de minutos y BORRA el trabajo de cron.
4. Abre ~/crm-fs-privado/clave-admin.txt, copia la clave y borra el archivo.
   Si el cron alcanzó a correr dos veces, el archivo dirá que la cuenta ya
   existe; en ese caso pide una clave nueva con «clave admin» (ver punto 8).


6. ENTRAR Y DEJARLO ANDANDO
---------------------------
1. Abre https://crm.innovaseg.cl
2. Entra con el usuario y la clave temporal. Te pide una clave propia y activar
   el segundo factor con una aplicación de autenticación (Google Authenticator,
   Microsoft Authenticator o similar).
3. El CRM parte con una base nueva y vacía: sin empresas, contactos, prospectos
   ni oportunidades. Si alguna vez ves datos de ejemplo (empresas inventadas
   como «Solar Andes»), es que no entraste o que la base no se cargó: entra con
   tu usuario y, si siguen ahí, usa Configuración > «Empezar con mis datos».
   Para traer una cartera existente: Configuración > «Restaurar respaldo».
4. En Configuración > Usuarios y equipos crea las cuentas: nombre, usuario, rol
   y subgerencia. Cada una recibe su clave temporal para entregarla a la persona.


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
con la clave inicial): crea en crm-fs-privado un archivo reiniciar-admin.txt
(Administrador de archivos > + Archivo), escribe adentro el usuario (o déjalo
vacío para «admin») y abre el CRM. Sale un aviso; en crm-fs-privado aparece
clave-admin.txt con una clave temporal nueva, la carpeta que el CRM está usando
y las cuentas que hay. Entra con esa clave y borra clave-admin.txt.

Respaldos: el CRM guarda uno por hora (últimos 3 días) y uno por día (último
mes) en crm-fs-privado/app/datos/historial. Igual conviene bajar una copia de
crm-fs-privado/app/datos una vez al mes, o incluir la carpeta de inicio en los
respaldos de cPanel (Respaldo / JetBackup).


9. ACTUALIZAR A UNA VERSIÓN NUEVA
---------------------------------
1. Arma el paquete de actualización:
       php herramientas/empaquetar-cpanel.php --actualizacion
   No trae config.php ni nada de datos/, así que no pisa tu configuración
   ni tu información.
2. Antes de subirlo, baja una copia de crm-fs-privado/app/datos.
3. Súbelo a /home/<usuario> y extrae encima («sobrescribir»).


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
