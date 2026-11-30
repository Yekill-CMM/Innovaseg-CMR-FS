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
otro: `pruebas/config.test.js` revisa que sean iguales. Lo que el administrador ajuste
después en Configuración se guarda aparte y manda sobre estos valores.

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
php herramientas/empaquetar-cpanel.php --admin=admin --admin-nombre="Nombre"   # con la cuenta de administrador lista
```

Se instala en el subdominio `crm.innovaseg.cl`. El zip separa lo público
(`crm.innovaseg.cl/`, la raíz del subdominio: `index.html`, un puente `api.php`,
`.htaccess` y `.user.ini`) de lo privado (`crm-fs-privado`: la API, `config.php`,
cuentas y `datos/`), que queda fuera de la raíz web. Las plantillas están en `cpanel/`
y la guía paso a paso en `docs/subir-a-cpanel.md` (va dentro del zip). El script se niega
a armar el paquete si `config.php` u otro archivo trae una clave. Con `--admin` el zip trae
`datos/cuentas.db` con el administrador y una clave inicial aleatoria, que se muestra al armar
y queda en un `.txt` junto al zip (nunca dentro del zip ni en git); el CRM obliga a cambiarla
y a activar el segundo factor en el primer ingreso.
