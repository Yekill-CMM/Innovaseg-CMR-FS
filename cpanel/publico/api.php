<?php
/* =========================================================================
   CRM FS - puente público hacia la API

   Este es el único archivo PHP que queda en la carpeta pública (la raíz del
   subdominio, p. ej. /home/usuario/crm.innovaseg.cl). No tiene lógica
   ni datos: busca la carpeta privada del CRM (crm-fs-privado), que vive fuera de
   la raíz web, y carga desde ahí la API real. Así config.php, las bases de datos,
   las cuentas y los respaldos nunca quedan al alcance del navegador.

   Reiniciar la clave del administrador sin Terminal: crea en crm-fs-privado un archivo
   llamado reiniciar-admin.txt (con el usuario adentro, o vacío para «admin») y abre el
   CRM. El puente deja una clave temporal nueva en crm-fs-privado/clave-admin.txt, borra
   reiniciar-admin.txt y la cuenta pide clave propia y segundo factor al entrar.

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

// Reinicio de la clave del administrador pedido desde el administrador de archivos (ver arriba).
$disparo = rtrim($CRM_PRIVADO, '/') . '/reiniciar-admin.txt';
if (is_file($disparo) && is_file(rtrim($CRM_PRIVADO, '/') . '/app/cuentas.php')) {
    $usuario = strtolower(trim((string) @file_get_contents($disparo)));
    if ($usuario === '' || !preg_match('/^[a-z0-9._@-]{3,60}$/', $usuario)) $usuario = 'admin';
    @unlink($disparo);
    if (!is_file($disparo)) {   // una sola vez: si no se pudo borrar, no se hace nada
        $salida = rtrim($CRM_PRIVADO, '/') . '/clave-admin.txt';
        $txt = "CRM FS - reinicio de la clave del administrador\n" . date('c') . "\nCarpeta privada en uso: $priv\n";
        try {
            date_default_timezone_set('America/Santiago');
            require rtrim($CRM_PRIVADO, '/') . '/app/cuentas.php';
            $pdo = ctaAbrir(rtrim($CRM_PRIVADO, '/') . '/app/datos');
            if (!$pdo) throw new Exception('Falta SQLite en el PHP del hosting (pdo_sqlite).');
            $fila = ctaFilaPorUsuario($pdo, $usuario);
            if (!$fila) {
                [$e, $id, $clave] = ctaCrear($pdo, (object) ['usuario' => $usuario, 'nombre' => 'Administrador', 'rol' => 'admin', 'equipo' => '', 'admin' => true]);
                if ($e) throw new Exception($e);
                $txt .= "No existía la cuenta «{$usuario}»: se creó como administrador.\n";
            } else {
                [$clave, $e] = ctaReiniciarClave($pdo, $fila['id'], null);
                if ($e) throw new Exception($e);
                ctaReiniciarSegundoFactor($pdo, $fila['id'], null);
                $txt .= "Cuenta «{$usuario}»: clave y segundo factor reiniciados, bloqueo quitado.\n";
            }
            $txt .= "Usuario: $usuario\nClave temporal: $clave\n\nAl entrar se pide una clave propia y activar el segundo factor.\nBorra este archivo cuando hayas entrado.\n\nCuentas en esta carpeta:\n";
            foreach ($pdo->query('SELECT usuario, rol, activo FROM usuarios ORDER BY usuario') as $r) $txt .= "  {$r['usuario']} ({$r['rol']}" . ((int) $r['activo'] ? '' : ', desactivada') . ")\n";
            $msg = 'Clave del administrador reiniciada. Ábrela en crm-fs-privado/clave-admin.txt y vuelve a cargar la página.';
        } catch (Throwable $x) {
            $txt .= "No se pudo reiniciar: " . $x->getMessage() . "\n";
            $msg = 'No se pudo reiniciar la clave; el motivo quedó en crm-fs-privado/clave-admin.txt.';
        }
        @file_put_contents($salida, $txt); @chmod($salida, 0600);
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

require $api;
