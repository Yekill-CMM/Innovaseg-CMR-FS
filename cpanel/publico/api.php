<?php
/* =========================================================================
   CRM FS - puente público hacia la API

   Este es el único archivo PHP que queda en la carpeta pública (la raíz del
   subdominio, p. ej. /home/usuario/crm.innovaseg.cl). No tiene lógica
   ni datos: busca la carpeta privada del CRM (crm-fs-privado), que vive fuera de
   la raíz web, y carga desde ahí la API real. Así config.php, las bases de datos,
   las cuentas y los respaldos nunca quedan al alcance del navegador.

   Si moviste la carpeta privada a otro lugar, escribe su ruta completa aquí:
       $CRM_PRIVADO = '/home/usuario/crm-fs-privado';
   ========================================================================= */
$CRM_PRIVADO = '';

if ($CRM_PRIVADO === '') {
    // Busca crm-fs-privado subiendo desde esta carpeta (crm.innovaseg.cl → inicio;
    // o public_html/crm → public_html → inicio).
    for ($n = 1; $n <= 4; $n++) {
        $c = dirname(__DIR__, $n) . '/crm-fs-privado';
        if (is_file($c . '/app/api.php')) { $CRM_PRIVADO = $c; break; }
        if (dirname(__DIR__, $n) === dirname(__DIR__, $n + 1)) break;   // llegó a la raíz del disco
    }
}

$api = rtrim($CRM_PRIVADO, '/') . '/app/api.php';
if ($CRM_PRIVADO === '' || !is_file($api)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => 'No se encontró la carpeta privada del CRM (crm-fs-privado). Revisa la instalación: debe quedar en tu carpeta de inicio, fuera de la carpeta pública.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Seguridad: si la carpeta privada quedó dentro de la raíz web, se avisa y no se usa.
$raizWeb = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$priv = realpath($CRM_PRIVADO);
// También si está dentro de cualquier public_html (p. ej. junto a la carpeta del subdominio),
// porque ahí la publica el dominio principal.
if ($priv && (strpos($priv . '/', '/public_html/') !== false || ($raizWeb && strpos($priv . '/', rtrim($raizWeb, '/') . '/') === 0))) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => 'La carpeta privada del CRM está dentro de la raíz web. Muévela a tu carpeta de inicio antes de usar el CRM.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require $api;
