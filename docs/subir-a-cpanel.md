CRM FS - CÓMO SUBIRLO A UN HOSTING cPANEL
=========================================

El paquete trae dos carpetas y esta guía:

    public_html/crm/     lo único que se ve desde internet: la pantalla (index.html),
                         un puente (api.php) y las protecciones (.htaccess, .user.ini)
    crm-fs-privado/      la API, config.php, cuentas, permisos y la carpeta datos,
                         donde quedan las bases y los respaldos

La carpeta privada va FUERA de public_html. Así, aunque alguien adivine un nombre
de archivo, no hay URL que llegue a la configuración, a las cuentas o a los datos.
No hace falta MySQL: el CRM guarda en SQLite, dentro de crm-fs-privado/app/datos.


0. ANTES DE EMPEZAR
-------------------
- Certificado SSL activo en el dominio (cPanel > SSL/TLS Status o AutoSSL).
  Sin HTTPS no se puede entrar.
- PHP 8.1 o superior: cPanel > MultiPHP Manager (o «Select PHP Version»).
- Extensiones de PHP encendidas: pdo_sqlite, sqlite3, mbstring y zlib.
  En «Select PHP Version» > Extensions se marcan; en MultiPHP suelen venir
  activas. Si falta SQLite, el CRM avisa al entrar.
- El zip. Se arma desde el repositorio con:
      php herramientas/empaquetar-cpanel.php
  y queda en dist/. Para armarlo desde otra rama sin cambiarte:
      php herramientas/empaquetar-cpanel.php --ref=<rama>


1. SUBIR Y EXTRAER
------------------
1. cPanel > Administrador de archivos.
2. Entra a tu carpeta de inicio (/home/<usuario>), NO a public_html.
3. Cargar > elige el zip. Cuando termine, clic derecho sobre el zip > Extraer.
4. Deben quedar:
       /home/<usuario>/public_html/crm/        (index.html, api.php)
       /home/<usuario>/crm-fs-privado/         (app/, herramientas/)
5. Borra el zip del servidor.
6. Los archivos que parten con punto (.htaccess, .user.ini) vienen ocultos.
   Para verlos: Configuración (arriba a la derecha) > «Mostrar archivos ocultos».

¿Prefieres un subdominio, tipo crm.tuempresa.cl? Créalo en cPanel > Dominios,
anota su carpeta raíz (por ejemplo /home/<usuario>/crm.tuempresa.cl) y mueve ahí
el contenido de public_html/crm. El puente encuentra solo la carpeta privada si
está hasta cuatro niveles más arriba. Si la dejaste en otro lado, abre el
api.php público y escribe la ruta en $CRM_PRIVADO.


2. PERMISOS
-----------
Lo normal en cPanel ya sirve: carpetas 755 y archivos 644. Solo revisa que
crm-fs-privado/app/datos sea 750 o 755 (clic derecho > Cambiar permisos).
Nunca uses 777.


3. CONFIGURACIÓN
----------------
Abre crm-fs-privado/app/config.php con «Editar». Viene sin claves y funciona tal
cual. Lo que se puede ajustar:
- CRM_NOMBRE: el nombre que aparece en la aplicación de autenticación.
- CRM_SESION_HORAS y CRM_SESION_INACTIVA_HORAS: duración de la sesión.
- CRM_CLAVE_AGENTE: déjala vacía mientras no conectes un agente.

(Si el paquete es de la versión de una sola clave, sin cuentas por persona,
ahí está CRM_CLAVE: cámbiala por una de al menos 10 caracteres.)


4. PRIMERA CUENTA (ADMINISTRADOR)
---------------------------------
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
   existe; en ese caso pide una clave nueva con «clave admin» (ver punto 7).


5. ENTRAR Y DEJARLO ANDANDO
---------------------------
1. Abre https://tudominio.cl/crm
2. Entra con el usuario y la clave temporal. Te pide una clave propia y activar
   el segundo factor con una aplicación de autenticación (Google Authenticator,
   Microsoft Authenticator o similar).
3. En Configuración, «Empezar con mis datos» o «Restaurar respaldo».
4. En Configuración > Usuarios y equipos crea las cuentas: nombre, usuario, rol
   y subgerencia. Cada una recibe su clave temporal para entregarla a la persona.


6. COMPRUEBA QUE QUEDÓ PROTEGIDO
--------------------------------
Desde el navegador, estas direcciones NO deben mostrar nada (403 o 404):
    https://tudominio.cl/crm/.htaccess
    https://tudominio.cl/crm/config.php
    https://tudominio.cl/crm/datos/
    https://tudominio.cl/crm-fs-privado/
Y http://tudominio.cl/crm (sin la s) debe saltar solo a https.


7. MANTENCIÓN
-------------
Desde la Terminal, en ~/crm-fs-privado:
    php herramientas/cuentas.php listar
    php herramientas/cuentas.php clave <usuario>             clave temporal nueva
    php herramientas/cuentas.php segundo-factor <usuario>    si perdió el celular

Respaldos: el CRM guarda uno por hora (últimos 3 días) y uno por día (último
mes) en crm-fs-privado/app/datos/historial. Igual conviene bajar una copia de
crm-fs-privado/app/datos una vez al mes, o incluir la carpeta de inicio en los
respaldos de cPanel (Respaldo / JetBackup).


8. ACTUALIZAR A UNA VERSIÓN NUEVA
---------------------------------
1. Arma el paquete de actualización:
       php herramientas/empaquetar-cpanel.php --actualizacion
   No trae config.php ni nada de datos/, así que no pisa tu configuración
   ni tu información.
2. Antes de subirlo, baja una copia de crm-fs-privado/app/datos.
3. Súbelo a la carpeta de inicio y extrae encima («sobrescribir»).


SI ALGO FALLA
-------------
- Error 500 en toda la página: el hosting no acepta alguna línea del .htaccess.
  Revisa cPanel > Métricas > Errores; la línea culpable sale ahí.
- «No se encontró la carpeta privada del CRM»: crm-fs-privado no quedó en tu
  carpeta de inicio. Muévela o escribe su ruta en $CRM_PRIVADO del api.php público.
- «La carpeta privada está dentro de la raíz web»: la extrajiste dentro de
  public_html. Muévela a /home/<usuario>.
- «Falta SQLite»: enciende pdo_sqlite y sqlite3 en «Select PHP Version».
- La página se recarga sin parar: pasa con Cloudflare en modo SSL «Flexible».
  Cámbialo a «Full».
