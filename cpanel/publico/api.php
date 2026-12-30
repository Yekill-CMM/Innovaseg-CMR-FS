<?php
/* =========================================================================
   CRM FS - puente público hacia la API

   Este es el único archivo PHP que queda en la carpeta pública (la raíz del
   subdominio, p. ej. /home/usuario/crm.innovaseg.cl). No tiene lógica
   ni datos: busca la carpeta privada del CRM (crm-fs-privado), que vive fuera de
   la raíz web, y carga desde ahí la API real. Así config.php, las bases de datos,
   las cuentas y los respaldos nunca quedan al alcance del navegador.

   Primer acceso: mientras no exista ninguna cuenta, el primer ingreso en la pantalla
   «Entrar al CRM» crea al administrador con el usuario que se escriba ahí, y la clave
   (al menos 10 caracteres) queda como clave inicial común: con ella parten también las
   demás cuentas. Enseguida se pide elegir una clave propia y activar el segundo factor.
   Desde que existe una cuenta, esto queda cerrado.

   Reiniciar la clave del administrador sin Terminal: crea en crm-fs-privado un archivo
   llamado reiniciar-admin.txt (con el usuario adentro, o vacío para «admin») y abre el
   CRM. El puente deja una clave temporal nueva en crm-fs-privado/clave-admin.txt, borra
   reiniciar-admin.txt y la cuenta pide clave propia y segundo factor al entrar.
   Si el archivo trae una segunda línea, esa es la clave: la cuenta parte con ella y queda
   fijada como clave inicial común para las demás.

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
    $lineas = preg_split('/\R/', trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) @file_get_contents($disparo))));
    $usuario = strtolower(trim($lineas[0])); $inicial = trim($lineas[1] ?? '');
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
            if ($inicial !== '' && ($e = ctaFijarInicial($pdo, $inicial, null))) throw new Exception($e);
            $fila = ctaFilaPorUsuario($pdo, $usuario);
            if (!$fila) {
                [$e, $id, $clave] = ctaCrear($pdo, (object) ['usuario' => $usuario, 'nombre' => 'Administrador', 'rol' => 'admin', 'equipo' => '', 'admin' => true], null, null, $inicial !== '');
                if ($e) throw new Exception($e);
                $txt .= "No existía la cuenta «{$usuario}»: se creó como administrador.\n";
            } else {
                [$clave, $e] = ctaReiniciarClave($pdo, $fila['id'], null, $inicial !== '');
                if ($e) throw new Exception($e);
                ctaReiniciarSegundoFactor($pdo, $fila['id'], null);
                $txt .= "Cuenta «{$usuario}»: clave y segundo factor reiniciados, bloqueo quitado.\n";
            }
            $txt .= "Usuario: $usuario\nClave temporal: " . ($clave !== '' ? $clave : 'la que escribiste en reiniciar-admin.txt (quedó como clave inicial común)') . "\n\nAl entrar se pide una clave propia y activar el segundo factor.\nBorra este archivo cuando hayas entrado.\n\nCuentas en esta carpeta:\n";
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

// Primer acceso (ver arriba): sin ninguna cuenta, el primer «entrar» define al administrador.
if (($_GET['accion'] ?? '') === 'entrar' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_file(rtrim($CRM_PRIVADO, '/') . '/app/cuentas.php')) {
    $dirDatos = rtrim($CRM_PRIVADO, '/') . '/app/datos';
    $contar = function () use ($dirDatos) {
        if (!is_file("$dirDatos/cuentas.db")) return 0;
        try { $p = new PDO('sqlite:' . "$dirDatos/cuentas.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); return (int) $p->query('SELECT COUNT(*) FROM usuarios')->fetchColumn(); }
        catch (Throwable $x) { return strpos($x->getMessage(), 'no such table') !== false ? 0 : -1; }   // base ilegible: no se toca
    };
    if ($contar() === 0) {
        $cuerpo = (string) file_get_contents('php://input');
        if (($_SERVER['HTTP_X_CRM_GZIP'] ?? '') === '1') $cuerpo = (string) @gzdecode($cuerpo);
        $in = json_decode($cuerpo);
        $responder = function ($cod, $j) { http_response_code($cod); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($j, JSON_UNESCAPED_UNICODE); exit; };
        if (is_object($in) && isset($in->usuario, $in->clave) && !isset($in->desafio) && ($_SERVER['HTTP_X_CRM'] ?? '') === '1') {
            if (!is_dir($dirDatos) && !@mkdir($dirDatos, 0750, true)) $responder(500, ['error' => 'No se pudo crear la carpeta de datos. Revisa los permisos de crm-fs-privado.']);
            $lock = fopen("$dirDatos/.lock-instalar", 'c');
            if (!$lock || !flock($lock, LOCK_EX)) $responder(500, ['error' => 'No se pudo preparar la instalación. Intenta de nuevo.']);
            if ($contar() === 0) {   // otra vez, ya con el candado: nadie se adelantó
                date_default_timezone_set('America/Santiago');
                require rtrim($CRM_PRIVADO, '/') . '/app/cuentas.php';
                $pdo = ctaAbrir($dirDatos);
                if (!$pdo) { flock($lock, LOCK_UN); $responder(500, ['error' => 'Falta SQLite en el PHP del hosting (pdo_sqlite).']); }
                $e = (string) $in->clave === '' ? 'Escribe una clave.' : ctaFijarInicial($pdo, $in->clave, null);
                if ($e) { flock($lock, LOCK_UN); $responder(400, ['error' => "Primer acceso: estás creando la cuenta de administrador. $e"]); }
                [$e, $id] = ctaCrear($pdo, (object) ['usuario' => $in->usuario, 'nombre' => 'Administrador', 'rol' => 'admin', 'equipo' => '', 'admin' => true], null, null, true);
                if ($e) { flock($lock, LOCK_UN); $responder(400, ['error' => "Primer acceso: estás creando la cuenta de administrador. $e"]); }
                @file_put_contents("$dirDatos/instalacion.log", date('c') . ' Primer acceso: se creó la cuenta de administrador «' . ctaNormUsuario($in->usuario) . '» desde ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . "\n", FILE_APPEND);
                $pdo = null;
            }
            flock($lock, LOCK_UN); fclose($lock);
            // Se repite la misma petición: ahora la atiende la API normal, que pide elegir una clave propia.
            header('Location: ' . ($_SERVER['REQUEST_URI'] ?? 'api.php?accion=entrar'), true, 307);
            exit;
        }
    }
}

require $api;
