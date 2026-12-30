# CRM FS

Versión multiusuario del CRM Comercial para First Security (producto de Innovaseg).

Nace de una copia del CRM Comercial, revisión 71 (commit 8551601 del repo CRM). La
documentación de esa base está en `docs/README_CRM_rev71.md`. De `local/` solo se trajo
`router.php`, que usan las pruebas; los scripts del servidor personal quedaron fuera.

## Configuración por defecto

`config/config-crm.default.json` tiene los valores con que parte una instalación nueva:
UF y USD de referencia, plazos por tipo de negocio, umbrales de seguimiento de ofertas,
inactividad de clientes, prospectos y oportunidades, aviso de vencimiento de ofertas y
la base de cálculo de metas (`metaBase`). No lleva datos reales ni claves.

El programa los tiene en `CONFIG_DEFAULT` (`app/index.html`). Si cambias uno, cambia el
otro: `pruebas/config.test.js` revisa que sean iguales. Lo que el gerente ajuste
después en Configuración se guarda aparte y manda sobre estos valores.

## Cuentas y permisos

Cada persona entra con su usuario, su clave y un código de 6 dígitos de una aplicación de
autenticación (segundo factor obligatorio). No hay clave compartida. La primera cuenta se
crea en el servidor con `php herramientas/cuentas.php crear-admin <usuario> "<Nombre>"`; las
demás, desde Configuración → Usuarios y equipos. Instalación: `docs/instalacion.txt`.

Los permisos los aplica el servidor (`app/permisos.php`); lo que una persona no puede ver
nunca llega a su navegador:

| Rol | Ve | Cambia |
|---|---|---|
| Ejecutivo | Empresas y contactos (todos); lo suyo en prospectos, planes, oportunidades, ofertas, tareas, actividades, facturas y actas; su meta | Lo suyo. Crea empresas y contactos y edita los que creó; en una empresa de otra persona solo agrega contactos, sitios, prospectos y oportunidades |
| Subgerente | Además, lo de su equipo y sus metas | Lo de su equipo (puede traspasar y asignar tareas dentro de él); edita todas las empresas y contactos |
| Gerente | Todo; además, un aviso cuando se crea, cambia o reinicia una cuenta de gerente, cuando se restaura un respaldo y cuando alguien desactivado queda con cartera | Todo lo comercial, la configuración y las metas; carga inicial, eliminar y fusionar empresas y contactos, iniciar y restaurar los datos, traspasar carteras y descargar la base |
| Administrador | Solo las cuentas: ningún dato comercial, tampoco empresas ni contactos | Las cuentas: crear, editar, desactivar, reiniciar clave y segundo factor, rol, equipo y clave inicial común. Ve el registro de accesos y cambios, y genera y restaura respaldos sin poder abrirlos ni descargarlos |

Quién hace cada función reservada está en una sola tabla, `PERM_FUNCIONES` (`app/permisos.php`).
Quien lleve la marca «También administra las cuentas» suma solo eso a su rol. Nadie cambia su
propio rol ni su equipo.

Restaurar un respaldo del servidor (`?accion=respaldos`) devuelve los registros a ese momento, para
todas las personas. La configuración, las metas, los correlativos y las cuentas siguen como están.
Antes se guarda el estado actual, así que se puede deshacer.

En empresas y contactos queda la trazabilidad: el servidor anota quién creó cada uno
(`createdBy`) y quién lo cambió por última vez (`updatedBy`, `updatedAt`), y la tabla `cambios`
guarda cada cambio con la persona, el valor anterior y el nuevo. Eliminarlos o fusionarlos es solo
del gerente. Metas: cada ejecutivo ve la suya, el subgerente las de su equipo y el gerente
las de todos.

Una actividad o tarea de otra persona sobre un registro que ves (por ejemplo, la gestión de tu
subgerente en tu oportunidad) también se ve, pero no se cambia. La meta del Excel de presupuesto
y el detalle del último funnel importado los ve solo el gerente.

Lo no permitido no se aplica y vuelve como aviso. Cada fila de `cambios` guarda la persona que
hizo el cambio, y el historial de cada registro lo muestra en la pantalla.

## Guardado registro por registro

Varias personas pueden trabajar a la vez sin pisarse (`app/guardado.php`). La pantalla manda solo
los registros que cambió, cada uno con la versión que tenía. El servidor aplica lo que nadie más
tocó; si otra persona cambió otros campos del mismo registro, junta los dos cambios; si cambió los
mismos campos (o lo eliminó), queda la versión del servidor y la pantalla avisa quién y cuándo lo
cambió. Todo pasa después por los mismos permisos. La copia completa queda solo para iniciar el
CRM, restaurar un respaldo o subir cambios hechos sin conexión.

## Oportunidades

Se crean y gestionan en el CRM: con «Nueva oportunidad» o al convertir un prospecto. El código es
automático, `OP-AAMMDD-NN` (fecha de creación y correlativo del día), y lo asigna el servidor, que
ve todas las oportunidades: el que muestra la pantalla antes de guardar es provisional. El código
no cambia después de creado. Quien la crea elige el tipo de negocio, que define los plazos de
seguimiento y la línea de la meta de presupuesto.

No entra nada por Excel: la pantalla ya no tiene «Importar funnel» y el servidor le pone código OP
a toda oportunidad nueva. El funnel solo se exporta, en el formato del Excel de Gerencia (punto 5
del plan). La meta del Excel de presupuesto se sigue cargando igual: es otra planilla y no trae
oportunidades.

## Pruebas

```
cd pruebas
npm install
npm test
```

## Subir a un hosting cPanel

```
php herramientas/empaquetar-cpanel.php                  # instalación nueva → dist/
php herramientas/empaquetar-cpanel.php --actualizacion  # sin config.php ni datos
php herramientas/empaquetar-cpanel.php --ref=<rama>     # desde otra rama, sin cambiarse
php herramientas/empaquetar-cpanel.php --publico=public_html/crm   # otra carpeta pública
php herramientas/empaquetar-cpanel.php --instalar-en=$HOME        # copia directo, sin zip (lo usa .cpanel.yml)
```

Se instala en el subdominio `crm.innovaseg.cl`. El zip separa lo público
(`crm.innovaseg.cl/`, la raíz del subdominio: `index.html`, un puente `api.php`,
`.htaccess` y `.user.ini`) de lo privado (`crm-fs-privado`: la API, `config.php`,
cuentas y `datos/`), que queda fuera de la raíz web. Las plantillas están en `cpanel/`
y la guía paso a paso en `docs/subir-a-cpanel.md` (va dentro del zip). El script se niega
a armar el paquete si `config.php` u otro archivo trae una clave. El zip no trae cuentas ni
datos de prueba: la base parte vacía, el `index.html` empaquetado no muestra la cartera de
ejemplo (su `seed()` devuelve una base vacía) y, mientras no exista ninguna cuenta, el primer
ingreso crea al administrador con el usuario y la clave que se escriban (el puente lo hace y
luego cierra esa puerta).

Para actualizar el servidor: `.github/workflows/desplegar-cpanel.yml` corre las pruebas y
publica `main` por FTPS con `herramientas/subir-ftp.sh` (dos cuentas FTP, una por carpeta),
sin borrar nada ni tocar `datos/`; `config.php` y la base vacía solo si faltan. Si el hosting
tiene «Git Version Control», `.cpanel.yml` hace lo mismo. Pasos en `docs/subir-a-cpanel.md`, punto 9.
