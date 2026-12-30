<?php
/* Pruebas del paquete para cPanel (herramientas/empaquetar-cpanel.php).
   Uso: php empaquetado.test.php <raíz del repositorio>
   Copia el código a una carpeta temporal (con datos y basura inventados que NO deben
   viajar), arma el zip, lo extrae como si fuera la carpeta de inicio del hosting y
   prueba que el puente público llega a la API privada. */
$REPO = realpath($argv[1] ?? (__DIR__ . '/..'));
$ok = 0; $fallas = 0;
function chk($cond, $msg) { global $ok, $fallas; if ($cond) $ok++; else { $fallas++; echo "FALLA: $msg\n"; } }
function copiar($de, $a) {
    if (is_dir($de)) { @mkdir($a, 0755, true); foreach (scandir($de) as $f) if ($f !== '.' && $f !== '..') copiar("$de/$f", "$a/$f"); }
    else copy($de, $a);
}
function correr($cmd) { exec($cmd . ' 2>&1', $o, $rc); return [$rc, implode("\n", $o)]; }
function borrar($d) { if ($d && is_dir($d)) exec('rm -rf ' . escapeshellarg($d)); }

$T = sys_get_temp_dir() . '/crm-fs-empaquetado-' . bin2hex(random_bytes(4));
register_shutdown_function(function () use ($T) { borrar($T); });
$R = "$T/repo";
foreach (['app', 'herramientas', 'cpanel', 'docs'] as $d) copiar("$REPO/$d", "$R/$d");
// Datos y archivos que nunca deben ir en el paquete
file_put_contents("$R/app/datos/crm.db", 'base inventada');
file_put_contents("$R/app/datos/crm.json.php", '<?php exit; ?>{"inventado":true}');
@mkdir("$R/app/datos/historial", 0755, true); file_put_contents("$R/app/datos/historial/h1.json.php", 'x');
file_put_contents("$R/app/notas.txt", 'apunte suelto');
file_put_contents("$R/herramientas/demo-extra.php", '<?php // demo');
$B = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$R/herramientas/empaquetar-cpanel.php");

/* ---------- 1. Instalación nueva ---------- */
[$rc, $out] = correr("$B --salida=" . escapeshellarg("$T/dist"));
chk($rc === 0, "el empaquetado termina bien: $out");
$zips = glob("$T/dist/crm-fs-cpanel-*.zip");
chk(count($zips) === 1, 'deja un solo zip en la carpeta de salida');
$zip = new ZipArchive(); $zip->open($zips[0]);
$nombres = [];
for ($i = 0; $i < $zip->numFiles; $i++) { $n = $zip->getNameIndex($i); if (substr($n, -1) !== '/') $nombres[] = $n; }
$pub = array_values(array_filter($nombres, function ($n) { return strpos($n, 'crm.innovaseg.cl/') === 0; }));
sort($pub);
chk($pub === ['crm.innovaseg.cl/.htaccess', 'crm.innovaseg.cl/.user.ini', 'crm.innovaseg.cl/api.php', 'crm.innovaseg.cl/index.html'],
    'en la raíz del subdominio solo van index.html, el puente api.php, .htaccess y .user.ini: ' . implode(', ', $pub));
foreach ($nombres as $n) chk(strpos($n, 'crm.innovaseg.cl/') === 0 || strpos($n, 'crm-fs-privado/') === 0 || $n === 'LEEME-INSTALACION.txt', "nada suelto fuera de las dos carpetas: $n");
chk(in_array('LEEME-INSTALACION.txt', $nombres, true), 'trae la guía LEEME-INSTALACION.txt');
foreach (['app/api.php', 'app/almacen.php', 'app/config.php', 'app/.htaccess', 'app/datos/.htaccess', '.htaccess'] as $f)
    chk(in_array("crm-fs-privado/$f", $nombres, true), "la carpeta privada trae $f");
if (is_file("$REPO/app/cuentas.php")) {
    chk(in_array('crm-fs-privado/app/cuentas.php', $nombres, true), 'trae cuentas.php');
    chk(in_array('crm-fs-privado/herramientas/cuentas.php', $nombres, true), 'trae la herramienta de cuentas');
}
$datos = array_values(array_filter($nombres, function ($n) { return strpos($n, '/datos/') !== false; }));
$conCuentas = is_file("$REPO/app/cuentas.php");
$esperado = $conCuentas ? ['crm-fs-privado/app/datos/.htaccess', 'crm-fs-privado/app/datos/crm.json.php'] : ['crm-fs-privado/app/datos/.htaccess'];
chk($datos === $esperado, 'de datos/ solo va su .htaccess' . ($conCuentas ? ' y la base nueva vacía' : '') . ': ' . implode(', ', $datos));
if ($conCuentas) {
    $base = $zip->getFromName('crm-fs-privado/app/datos/crm.json.php');
    chk(strpos($base, "<?php exit; ?>\n") === 0, 'la base vacía va protegida como .json.php');
    $doc = json_decode(substr($base, strlen("<?php exit; ?>\n")));
    chk(isset($doc->data) && $doc->data->mode === 'real', 'la base parte en modo real (sin datos de ejemplo)');
    $llenas = [];
    foreach (['companies', 'contacts', 'leads', 'opps', 'offers', 'activities', 'tasks', 'invoices', 'recepciones', 'plans', 'audit'] as $k) if (!isset($doc->data->$k) || count($doc->data->$k)) $llenas[] = $k;
    chk(!$llenas, 'la base nueva no trae empresas, contactos, prospectos, oportunidades ni nada más: ' . implode(', ', $llenas));
    chk(strpos($base, 'Solar Andes') === false && strpos($base, 'Taltal') === false, 'no trae nada de los datos de ejemplo');
}
foreach ($nombres as $n) {
    chk(!preg_match('/\.(db|json|txt|log|lock|tmp)$|\.json\.php$/', $n) || $n === 'LEEME-INSTALACION.txt' || $n === 'crm-fs-privado/app/datos/crm.json.php', "sin bases, JSON ni sueltos: $n");
    chk(strpos($n, 'demo') === false && strpos($n, 'empaquetar') === false && strpos($n, 'pruebas/') === false && strpos($n, 'docs/') === false, "sin demo, pruebas ni documentos internos: $n");
}
$idxPaq = $zip->getFromName('crm.innovaseg.cl/index.html'); $idxOrig = file_get_contents("$REPO/app/index.html");
chk(strpos($idxPaq, 'function seed(){return crmVacio()}') !== false && strpos($idxPaq, 'function seedEjemplos(){') !== false, 'index.html empaquetado: seed() devuelve una base vacía');
chk(str_replace([preg_replace('/function seed\(\)\{return crmVacio\(\)\}\nfunction seedEjemplos\(\)\{.*/s', '', substr($idxPaq, strpos($idxPaq, 'function crmVacio(){'))), "function seed(){return crmVacio()}\nfunction seedEjemplos(){"], ['', 'function seed(){'], $idxPaq) === $idxOrig, 'index.html empaquetado: fuera de eso, idéntico al del programa');
file_put_contents("$T/index-paquete.html", $idxPaq);
[$rc, $out] = correr('node ' . escapeshellarg(__DIR__ . '/empaquetado-pantalla.test.js') . ' ' . escapeshellarg("$T/index-paquete.html") . ' ' . escapeshellarg("$REPO/app/index.html"));
echo $out, "\n";
chk($rc === 0, 'la pantalla empaquetada no muestra datos de ejemplo (jsdom)');
chk($zip->getFromName('crm-fs-privado/app/api.php') === file_get_contents("$REPO/app/api.php"), 'la API privada es la del programa, sin cambios');
$ht = $zip->getFromName('crm.innovaseg.cl/.htaccess');
chk(strpos($ht, 'RewriteRule !^(index\.html|api\.php)?$ - [F,L]') !== false, '.htaccess público: lista blanca con solo index.html y api.php');
chk(strpos($ht, 'Options -Indexes') !== false && strpos($ht, '%{HTTPS} off') !== false, '.htaccess público: sin listado y con HTTPS');
chk(strpos($zip->getFromName('crm-fs-privado/.htaccess'), 'Require all denied') !== false, '.htaccess privado niega todo');
chk(strpos($zip->getFromName('crm-fs-privado/app/.htaccess'), 'Require all denied') !== false, '.htaccess de app privada niega todo');
$zip->close();

/* ---------- 2. El puente llega a la API privada ---------- */
$H = "$T/home";
$zip->open($zips[0]); $zip->extractTo($H); $zip->close();
function servidor($raiz) {
    $port = 20000 + random_int(0, 999);
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $raiz], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
    return [$p, $port];
}
function pedir($port, $q) {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'header' => "X-CRM: 1\r\nContent-Type: application/json", 'ignore_errors' => true, 'timeout' => 20]]);
    $r = @file_get_contents("http://127.0.0.1:$port$q", false, $ctx);
    preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m);
    return [(int) ($m[1] ?? 0), $r, json_decode((string) $r)];
}
[$srv, $port] = servidor("$H/crm.innovaseg.cl");
[$c, $txt, $j] = pedir($port, '/api.php?accion=rev');
chk($c > 0 && is_object($j) && strpos($txt, 'carpeta privada') === false, "el puente carga la API real (respuesta $c: $txt)");
[$c, $txt] = pedir($port, '/');
chk($c === 200 && strpos($txt, '<html') !== false, 'la portada sirve index.html');
proc_terminate($srv);
chk(!is_dir("$H/crm.innovaseg.cl/datos"), 'nunca se crea una carpeta datos dentro de la carpeta pública');

// Sin carpeta privada: error claro, sin rutas del servidor
rename("$H/crm-fs-privado", "$H/otro-nombre");
[$srv, $port] = servidor("$H/crm.innovaseg.cl");
[$c, $txt, $j] = pedir($port, '/api.php?accion=rev');
chk($c === 500 && isset($j->error) && strpos($j->error, 'crm-fs-privado') !== false, "sin carpeta privada responde 500 con aviso: $txt");
chk(strpos($txt, $H) === false, 'el aviso no muestra rutas del servidor');
proc_terminate($srv);

// Ruta fija en el puente
$puente = file_get_contents("$H/crm.innovaseg.cl/api.php");
file_put_contents("$H/crm.innovaseg.cl/api.php", str_replace("\$CRM_PRIVADO = '';", "\$CRM_PRIVADO = " . var_export("$H/otro-nombre", true) . ';', $puente));
[$srv, $port] = servidor("$H/crm.innovaseg.cl");
[$c, $txt] = pedir($port, '/api.php?accion=rev');
chk(strpos($txt, 'carpeta privada') === false, "con la ruta escrita en el puente encuentra la carpeta movida ($c)");
proc_terminate($srv);
file_put_contents("$H/crm.innovaseg.cl/api.php", $puente);

// Subcarpeta (--publico=public_html/crm), también la raíz que algunos cPanel dan al subdominio
[$rc, $out] = correr("$B --publico=public_html/crm --salida=" . escapeshellarg("$T/dist5"));
chk($rc === 0, "se arma con --publico=public_html/crm: $out");
$z5 = glob("$T/dist5/*.zip"); $H5 = "$T/home5";
$zip->open($z5[0]); $zip->extractTo($H5);
chk($zip->locateName('public_html/crm/api.php') !== false && $zip->locateName('crm.innovaseg.cl/api.php') === false, 'con --publico la carpeta pública cambia de nombre');
$zip->close();
[$srv, $port] = servidor("$H5/public_html");
[$c, $txt] = pedir($port, '/crm/api.php?accion=rev');
chk(strpos($txt, 'carpeta privada') === false, "desde public_html/crm el puente encuentra la carpeta privada dos niveles arriba ($c)");
proc_terminate($srv);
[$rc, $out] = correr("$B --publico=../fuera --salida=" . escapeshellarg("$T/dist6"));
chk($rc !== 0, 'rechaza una carpeta pública con ..');

// Subdominio dentro de public_html y carpeta privada a su lado (también dentro de public_html): se niega
@mkdir("$H5/public_html/sub.ejemplo.cl", 0755, true);
copy("$H5/public_html/crm/api.php", "$H5/public_html/sub.ejemplo.cl/api.php");
rename("$H5/crm-fs-privado", "$H5/public_html/crm-fs-privado");
[$srv, $port] = servidor("$H5/public_html/sub.ejemplo.cl");
[$c, $txt, $j] = pedir($port, '/api.php?accion=rev');
chk($c === 500 && isset($j->error) && strpos($j->error, 'dentro de la raíz web') !== false, "carpeta privada junto al subdominio dentro de public_html: se niega ($txt)");
proc_terminate($srv);
rename("$H5/public_html/crm-fs-privado", "$H5/crm-fs-privado");
[$srv, $port] = servidor("$H5/public_html/sub.ejemplo.cl");
[$c, $txt] = pedir($port, '/api.php?accion=rev');
chk(strpos($txt, 'carpeta privada') === false && strpos($txt, 'raíz web') === false, "subdominio en public_html con la carpeta privada en el inicio: la encuentra sola ($c)");
proc_terminate($srv);

// Carpeta privada dentro de la raíz web: se niega
rename("$H5/crm-fs-privado", "$H5/public_html/crm-fs-privado");
[$srv, $port] = servidor("$H5/public_html");
[$c, $txt, $j] = pedir($port, '/crm/api.php?accion=rev');
chk($c === 500 && isset($j->error) && strpos($j->error, 'dentro de la raíz web') !== false, "carpeta privada dentro de public_html: se niega a usarla ($txt)");
proc_terminate($srv);

/* ---------- 3. Actualización: sin config.php ---------- */
[$rc, $out] = correr("$B --actualizacion --salida=" . escapeshellarg("$T/dist2"));
chk($rc === 0, "el paquete de actualización se arma: $out");
$z2 = glob("$T/dist2/crm-fs-cpanel-actualizacion-*.zip");
$zip->open($z2[0]);
chk($zip->locateName('crm-fs-privado/app/config.php') === false, 'la actualización no trae config.php (no pisa la del servidor)');
chk($zip->locateName('crm-fs-privado/app/datos/crm.json.php') === false && $zip->locateName('crm-fs-privado/app/datos/cuentas.db') === false, 'la actualización no trae nada de datos');
chk($zip->locateName('crm-fs-privado/app/api.php') !== false, 'la actualización sí trae el código');
$zip->close();

/* ---------- 4. Nunca empaqueta claves ---------- */
$cfg = file_get_contents("$R/app/config.php");
file_put_contents("$R/app/config.php", $cfg . "\ndefine('CRM_CLAVE_EXTRA', 'una-clave-real-de-verdad-123');\n");
[$rc, $out] = correr("$B --salida=" . escapeshellarg("$T/dist3"));
chk($rc !== 0 && strpos($out, 'CRM_CLAVE_EXTRA') !== false, "se niega si config.php trae una clave: $out");
chk(!glob("$T/dist3/*.zip"), 'y no deja zip');
file_put_contents("$R/app/config.php", $cfg);
file_put_contents("$R/app/permisos-extra.php", '<?php $k = "sk-ant-api03-ABCDEFGHIJKLMNOPQRST";');
[$rc, $out] = correr("$B --salida=" . escapeshellarg("$T/dist4"));
chk($rc !== 0 && strpos($out, 'clave') !== false, "se niega si un archivo trae una clave de API: $out");
unlink("$R/app/permisos-extra.php");

/* ---------- 5. Sin usuarios precargados; primer acceso define al administrador ---------- */
[$rc, $out] = correr("$B --admin=admin --salida=" . escapeshellarg("$T/dist7"));
chk($rc !== 0, 'ya no existe la opción --admin');
$zip->open($zips[0]);
chk($zip->locateName('crm-fs-privado/app/datos/cuentas.db') === false, 'el zip no trae cuentas (ni admin ni usuarios de prueba)');
$zip->close();
if (is_file("$REPO/app/cuentas.php")) {
    if (is_dir("$H5/public_html/crm-fs-privado")) rename("$H5/public_html/crm-fs-privado", "$H5/crm-fs-privado");
    [$srv, $port] = servidor("$H5/public_html");   // instalación del punto 2b: public_html/crm, privada en el inicio
    $post = function ($cuerpo, $seguir = true) use ($port) {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "X-CRM: 1\r\nX-CRM-Gzip: 1\r\nContent-Type: application/octet-stream", 'content' => gzencode(json_encode($cuerpo)), 'ignore_errors' => true, 'timeout' => 20, 'follow_location' => 0]]);
        $r = @file_get_contents("http://127.0.0.1:$port/crm/api.php?accion=entrar", false, $ctx);
        preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m); $c = (int) ($m[1] ?? 0);
        if ($c === 307 && $seguir) return ($GLOBALS['__post'])($cuerpo, false);   // como fetch: repite la petición
        return [$c, json_decode((string) $r)];
    };
    $GLOBALS['__post'] = $post;
    $D5 = "$H5/crm-fs-privado/app/datos";
    [$c, $j] = $post(['usuario' => 'admin', 'clave' => 'corta1']);
    chk($c === 400 && strpos($j->error ?? '', 'Primer acceso') !== false, 'primer acceso con clave débil: avisa y no crea nada');
    [$c, $j] = $post(['usuario' => 'admin', 'clave' => '9876543210#']);
    chk($c === 200 && ($j->paso ?? '') === 'nueva-clave', 'primer acceso: crea al administrador con la clave inicial y pide cambiarla: ' . json_encode($j));
    $pdo = new PDO('sqlite:' . "$D5/cuentas.db");
    $r = $pdo->query('SELECT usuario, rol, admin, clave_temporal FROM usuarios')->fetchAll(PDO::FETCH_ASSOC); $pdo = null;
    chk(count($r) === 1 && $r[0]['usuario'] === 'admin' && $r[0]['rol'] === 'admin' && (int) $r[0]['admin'] === 1 && (int) $r[0]['clave_temporal'] === 1, 'queda una sola cuenta, administrador, con la clave por cambiar');
    [$c, $j] = $post(['desafio' => $j->desafio ?? '', 'nueva_clave' => 'Clave-Inventada-2026']);
    chk($c === 200 && ($j->paso ?? '') === 'activar', 'elige la propia y sigue con el segundo factor');
    $pdo = new PDO('sqlite:' . "$D5/cuentas.db");
    chk(password_verify('9876543210#', (string) $pdo->query("SELECT v FROM ajustes_cuentas WHERE k = 'clave_inicial'")->fetchColumn()), 'esa clave queda como inicial común para las demás cuentas'); $pdo = null;
    chk(strpos((string) @file_get_contents("$D5/instalacion.log"), 'administrador «admin»') !== false, 'queda registrado en instalacion.log');
    [$c, $j] = $post(['usuario' => 'intruso', 'clave' => 'Otra-Clave-Inventada-1']);
    chk($c !== 200 || !isset($j->paso), 'con una cuenta creada, el primer acceso queda cerrado');
    $pdo = new PDO('sqlite:' . "$D5/cuentas.db");
    chk((int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() === 1, 'no se creó una segunda cuenta'); $pdo = null;
    // Reinicio sin Terminal: reiniciar-admin.txt en la carpeta privada
    file_put_contents("$H5/crm-fs-privado/reiniciar-admin.txt", "admin\n");
    [$c, $txt] = pedir($port, '/crm/api.php?accion=rev');
    chk($c === 503 && strpos($txt, 'clave-admin.txt') !== false, "con reiniciar-admin.txt el puente reinicia y avisa: $txt");
    chk(!is_file("$H5/crm-fs-privado/reiniciar-admin.txt"), 'borra reiniciar-admin.txt (una sola vez)');
    $info = (string) @file_get_contents("$H5/crm-fs-privado/clave-admin.txt");
    preg_match('/Clave temporal: (\S+)/', $info, $m2); $nueva = $m2[1] ?? '';
    chk($nueva !== '', 'deja una clave temporal nueva en clave-admin.txt');
    chk(strpos($info, 'Carpeta privada en uso:') !== false && strpos($info, 'admin (admin)') !== false, 'clave-admin.txt dice qué carpeta usa y qué cuentas hay');
    [$c, $j] = $post(['usuario' => 'admin', 'clave' => 'Clave-Inventada-2026']);
    chk(!isset($j->paso), 'la clave anterior ya no sirve');
    [$c, $j] = $post(['usuario' => 'admin', 'clave' => $nueva]);
    chk(($j->paso ?? '') === 'nueva-clave', 'con la clave del reinicio entra y pide clave nueva');
    // Con una segunda línea, la cuenta parte con esa clave
    file_put_contents("$H5/crm-fs-privado/reiniciar-admin.txt", "\xEF\xBB\xBFadmin\r\n0123456789#\r\n");
    [$c] = pedir($port, '/crm/api.php?accion=rev');
    [, $j] = $post(['usuario' => 'admin', 'clave' => '0123456789#']);
    chk($c === 503 && ($j->paso ?? '') === 'nueva-clave', 'reiniciar-admin.txt con usuario y clave: entra con esa clave y pide cambiarla');
    chk(strpos((string) file_get_contents("$H5/crm-fs-privado/clave-admin.txt"), '0123456789#') === false, 'clave-admin.txt no repite esa clave');
    [$c] = pedir($port, '/crm/api.php?accion=rev');
    chk($c !== 503, 'sin el archivo, el puente vuelve a la API normal');
    proc_terminate($srv);
}

/* ---------- 6. Despliegue directo (--instalar-en, lo usa .cpanel.yml) ---------- */
$HD = "$T/home-deploy"; mkdir("$HD/public_html", 0755, true);
$D = "$B --instalar-en=" . escapeshellarg($HD) . " --publico=public_html/crm.innovaseg.cl";
[$rc, $out] = correr($D);
chk($rc === 0, "primer despliegue: $out");
chk(is_file("$HD/public_html/crm.innovaseg.cl/index.html") && is_file("$HD/public_html/crm.innovaseg.cl/api.php") && is_file("$HD/crm-fs-privado/app/api.php"), 'deja la carpeta pública y la privada');
chk(is_file("$HD/crm-fs-privado/app/config.php"), 'crea config.php si falta');
chk(!is_file("$HD/LEEME-INSTALACION.txt") && !glob("$HD/*.zip"), 'no deja la guía ni un zip');
if ($conCuentas) chk(is_file("$HD/crm-fs-privado/app/datos/crm.json.php"), 'sin datos previos, deja la base vacía');
chk(strpos(file_get_contents("$HD/public_html/crm.innovaseg.cl/index.html"), 'function seed(){return crmVacio()}') !== false, 'el index.html desplegado no trae datos de ejemplo');
// El servidor ya tiene datos, cuentas y su propia config: redesplegar no los toca
file_put_contents("$HD/crm-fs-privado/app/config.php", "<?php // config del servidor\n");
file_put_contents("$HD/crm-fs-privado/app/datos/crm.json.php", 'DATOS-DEL-SERVIDOR');
file_put_contents("$HD/crm-fs-privado/app/datos/cuentas.db", 'CUENTAS-DEL-SERVIDOR');
file_put_contents("$HD/crm-fs-privado/app/api.php", 'versión vieja');
[$rc, $out] = correr($D);
chk($rc === 0, "segundo despliegue: $out");
chk(file_get_contents("$HD/crm-fs-privado/app/config.php") === "<?php // config del servidor\n", 'no pisa el config.php del servidor');
chk(file_get_contents("$HD/crm-fs-privado/app/datos/crm.json.php") === 'DATOS-DEL-SERVIDOR' && file_get_contents("$HD/crm-fs-privado/app/datos/cuentas.db") === 'CUENTAS-DEL-SERVIDOR', 'no toca la base ni las cuentas');
chk(file_get_contents("$HD/crm-fs-privado/app/api.php") === file_get_contents("$REPO/app/api.php"), 'sí actualiza el código');
chk(!glob("$HD/crm-fs-privado/app/*.nuevo-*"), 'no deja archivos temporales');
[$rc] = correr("$B --instalar-en=relativa");
chk($rc !== 0, '--instalar-en exige una ruta completa');
$yml = @file_get_contents("$REPO/.cpanel.yml");
chk($yml && strpos($yml, '--instalar-en=$HOME') !== false && strpos($yml, 'deployment:') !== false, '.cpanel.yml despliega con --instalar-en=$HOME');

echo "empaquetado: $ok correctas, $fallas fallas\n";
exit($fallas ? 1 : 0);
