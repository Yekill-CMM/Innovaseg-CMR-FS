<?php
/* =========================================================================
   CRM FS - arma el paquete para subir a un hosting cPanel

   Uso (desde la carpeta del repositorio):
     php herramientas/empaquetar-cpanel.php                     instalación nueva, desde los archivos actuales
     php herramientas/empaquetar-cpanel.php --actualizacion     sin config.php ni datos (para actualizar)
     php herramientas/empaquetar-cpanel.php --ref=<rama|commit> desde una rama o commit de git, sin cambiarse de rama
     php herramientas/empaquetar-cpanel.php --salida=<carpeta>  dónde dejar el zip (por defecto dist/)
     php herramientas/empaquetar-cpanel.php --instalar-en=<carpeta de inicio>
                                                                en vez de un zip, copia los archivos directo al
                                                                servidor (lo usa .cpanel.yml al desplegar desde git).
                                                                Nunca toca datos/ (cuentas, base, respaldos) ni un
                                                                config.php existente; los crea solo si faltan.
     php herramientas/empaquetar-cpanel.php --publico=<carpeta> carpeta pública dentro del zip (por defecto
                                                                crm.innovaseg.cl, la raíz del subdominio;
                                                                para una subcarpeta: --publico=public_html/crm)

   El zip trae dos carpetas, pensadas para extraerse en la carpeta de inicio del hosting
   (/home/<usuario>):
     crm.innovaseg.cl/  raíz del subdominio, lo único visible desde internet: index.html, el puente api.php,
                        .htaccess y .user.ini
     crm-fs-privado/    la API real, config.php, cuentas, permisos y la carpeta datos
                        (bases SQLite y respaldos). Queda fuera de la raíz web.
   Nunca incluye datos guardados, bases, respaldos, pruebas, documentos internos ni la
   herramienta de demostración. La guía va dentro como LEEME-INSTALACION.txt.
   ========================================================================= */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('America/Santiago');

$RAIZ = dirname(__DIR__);
$publico = 'crm.innovaseg.cl'; $instalarEn = null;
$ref = null; $salida = $RAIZ . '/dist'; $actualizacion = false;
foreach (array_slice($argv, 1) as $a) {
    if (strpos($a, '--ref=') === 0) $ref = substr($a, 6);
    elseif (strpos($a, '--salida=') === 0) $salida = substr($a, 9);
    elseif (strpos($a, '--instalar-en=') === 0) $instalarEn = rtrim(substr($a, 14), '/');
    elseif (strpos($a, '--publico=') === 0) $publico = trim(substr($a, 10), '/');
    elseif ($a === '--actualizacion') $actualizacion = true;
    else { fwrite(STDERR, "Opción desconocida: $a\nUso: php herramientas/empaquetar-cpanel.php [--actualizacion] [--ref=<rama|commit>] [--salida=<carpeta>] [--publico=<carpeta>]\n"); exit(1); }
}
if (!preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)?$#', $publico) || strpos($publico, '..') !== false || preg_match('#^crm-fs-privado(/|$)#', $publico)) {
    fwrite(STDERR, "--publico debe ser una carpeta simple, como crm.innovaseg.cl o public_html/crm.\n"); exit(1);
}

function git(array $args, $raiz) {
    $cmd = 'git -C ' . escapeshellarg($raiz);
    foreach ($args as $x) $cmd .= ' ' . escapeshellarg($x);
    exec($cmd . ' 2>/dev/null', $out, $rc);
    return $rc === 0 ? implode("\n", $out) : null;
}

function archivosDe($raiz, array $carpetas) {
    $r = [];
    foreach ($carpetas as $d) {
        if (!is_dir("$raiz/$d")) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$raiz/$d", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $r[] = substr(str_replace('\\', '/', $f->getPathname()), strlen($raiz) + 1);
    }
    return $r;
}
function plantillas($raiz) {
    $r = archivosDe($raiz, ['cpanel']);
    if (is_file("$raiz/docs/subir-a-cpanel.md")) $r[] = 'docs/subir-a-cpanel.md';
    return $r;
}

/* ---------- Origen de los archivos: carpeta actual o una referencia de git ---------- */
if ($ref !== null) {
    if (git(['rev-parse', '--verify', '--quiet', $ref . '^{commit}'], $RAIZ) === null) { fwrite(STDERR, "No existe la rama o commit «{$ref}».\n"); exit(1); }
    // El código (app/, herramientas/) sale de la referencia; las plantillas de cPanel y la guía,
    // de la carpeta actual, para poder empaquetar ramas que aún no las tienen.
    $lista = array_filter(explode("\n", (string) git(['ls-tree', '-r', '--name-only', $ref, '--', 'app', 'herramientas'], $RAIZ)));
    $lista = array_merge($lista, plantillas($RAIZ));
    $leer = function ($ruta) use ($ref, $RAIZ) {
        if (strpos($ruta, 'cpanel/') === 0 || strpos($ruta, 'docs/') === 0) return @file_get_contents("$RAIZ/$ruta");
        $cmd = 'git -C ' . escapeshellarg($RAIZ) . ' show ' . escapeshellarg($ref . ':' . $ruta);
        $c = shell_exec($cmd . ' 2>/dev/null');
        return $c === null ? false : $c;
    };
    $version = (string) git(['rev-parse', '--short', $ref], $RAIZ);
} else {
    $lista = array_merge(archivosDe($RAIZ, ['app', 'herramientas']), plantillas($RAIZ));
    $leer = function ($ruta) use ($RAIZ) { return @file_get_contents("$RAIZ/$ruta"); };
    $version = (string) git(['rev-parse', '--short', 'HEAD'], $RAIZ);
    if ($version !== '' && trim((string) git(['status', '--porcelain', '--', 'app', 'herramientas', 'cpanel'], $RAIZ)) !== '') $version .= '-cambios';
}
if ($version === '') $version = 'sin-git';
sort($lista);
$hay = array_flip($lista);
foreach (['app/index.html', 'app/api.php', 'cpanel/publico/api.php', 'cpanel/publico/.htaccess', 'cpanel/privado/.htaccess'] as $req)
    if (!isset($hay[$req])) { fwrite(STDERR, "Falta $req en el origen; no se arma el paquete.\n"); exit(1); }

/* ---------- Qué va y adónde ---------- */
$PUB = $publico . '/'; $PRIV = 'crm-fs-privado/';
$archivos = [];   // ruta en el zip => ruta en el origen
$archivos[$PUB . 'index.html'] = 'app/index.html';
$archivos[$PUB . 'api.php'] = 'cpanel/publico/api.php';
$archivos[$PUB . '.htaccess'] = 'cpanel/publico/.htaccess';
if (isset($hay['cpanel/publico/.user.ini'])) $archivos[$PUB . '.user.ini'] = 'cpanel/publico/.user.ini';
$archivos[$PRIV . '.htaccess'] = 'cpanel/privado/.htaccess';
$archivos[$PRIV . 'app/.htaccess'] = 'cpanel/privado/.htaccess';

foreach ($lista as $r) {
    if (strpos($r, 'app/') === 0) {
        $base = substr($r, 4);
        if ($base === 'index.html' || $base === '.htaccess') continue;              // index va a public; .htaccess se reemplaza
        if (strpos($base, 'datos/') === 0) { if ($base === 'datos/.htaccess') $archivos[$PRIV . 'app/' . $base] = $r; continue; }   // nunca datos guardados
        if ($base === 'config.php' && $actualizacion) continue;                     // no pisar la configuración del servidor
        if (!preg_match('/\.php$/', $base)) continue;                               // solo código del servidor
        $archivos[$PRIV . 'app/' . $base] = $r;
    } elseif (strpos($r, 'herramientas/') === 0) {
        $base = substr($r, 13);
        if (preg_match('/^(demo|empaquetar)/', $base) || !preg_match('/\.php$/', $base)) continue;   // sin demo ni este script
        $archivos[$PRIV . 'herramientas/' . $base] = $r;
    }
}
if (!isset($archivos[$PRIV . 'app/datos/.htaccess'])) $archivos[$PRIV . 'app/datos/.htaccess'] = 'cpanel/privado/.htaccess';
if (isset($hay['docs/subir-a-cpanel.md'])) $archivos['LEEME-INSTALACION.txt'] = 'docs/subir-a-cpanel.md';
if (!$actualizacion && !isset($archivos[$PRIV . 'app/config.php'])) { fwrite(STDERR, "Falta app/config.php en el origen.\n"); exit(1); }

/* ---------- Revisión de seguridad antes de empaquetar ---------- */
$contenidos = [];
foreach ($archivos as $dest => $orig) {
    $c = $leer($orig);
    if ($c === false) { fwrite(STDERR, "No se pudo leer $orig\n"); exit(1); }
    $contenidos[$dest] = $c;
}
if (isset($contenidos[$PRIV . 'app/config.php'])) {
    $cfg = '';   // el código sin comentarios (los comentarios traen ejemplos de clave)
    foreach (token_get_all($contenidos[$PRIV . 'app/config.php']) as $t)
        if (!is_array($t) || ($t[0] !== T_COMMENT && $t[0] !== T_DOC_COMMENT)) $cfg .= is_array($t) ? $t[1] : $t;
    // Cualquier constante con «CLAVE» debe ir vacía o con el texto de ejemplo.
    if (preg_match_all("/define\\(\\s*'([A-Z_]*CLAVE[A-Z_]*)'\\s*,\\s*'([^']*)'/", $cfg, $m, PREG_SET_ORDER))
        foreach ($m as $d) if ($d[2] !== '' && $d[2] !== 'CAMBIA-ESTA-CLAVE') { fwrite(STDERR, "config.php trae un valor en {$d[1]}. El paquete no lleva claves: déjala vacía en el repositorio.\n"); exit(1); }
}
foreach ($contenidos as $dest => $c)
    if (preg_match('/sk-ant-[A-Za-z0-9_-]{10,}|-----BEGIN [A-Z ]*PRIVATE KEY-----/', $c)) { fwrite(STDERR, "$dest parece contener una clave. No se arma el paquete.\n"); exit(1); }

/* ---------- Base nueva y vacía (solo instalación nueva) ----------
   Sin esto, el navegador mostraría los datos de ejemplo de index.html hasta que alguien
   apretara «Empezar con mis datos». Con un crm.json.php vacío en modo real, la primera
   carga ya parte sin empresas, contactos, prospectos ni oportunidades. */
if (!$actualizacion && isset($hay['app/cuentas.php'])) {
    $cfgDef = null;
    if ($ref !== null) { $j = shell_exec('git -C ' . escapeshellarg($RAIZ) . ' show ' . escapeshellarg($ref . ':config/config-crm.default.json') . ' 2>/dev/null'); if ($j) $cfgDef = json_decode($j, true); }
    if (!$cfgDef && is_file("$RAIZ/config/config-crm.default.json")) $cfgDef = json_decode(file_get_contents("$RAIZ/config/config-crm.default.json"), true);
    $ms = (int) round(microtime(true) * 1000);
    $vacio = ['v' => 5, 'mode' => 'real', 'lastBackup' => '', 'companies' => [], 'contacts' => [], 'leads' => [], 'opps' => [], 'offers' => [],
        'activities' => [], 'tasks' => [], 'invoices' => [], 'recepciones' => [], 'plans' => [], 'audit' => [], 'fusiones' => [],
        'config' => $cfgDef ?: new stdClass(), 'seq' => ['opp' => 0, 'offer' => 0, 'lead' => 0], 'savedAt' => $ms];
    $contenidos[$PRIV . 'app/datos/crm.json.php'] = "<?php exit; ?>\n" . json_encode(['rev' => 1, 'savedAt' => $ms, 'data' => $vacio], JSON_UNESCAPED_UNICODE);
}

/* ---------- Pantalla sin datos de ejemplo ----------
   index.html trae una cartera inventada (seed) que se muestra mientras no hay datos del
   servidor, incluso antes de iniciar sesión. En el paquete, seed() devuelve una base vacía:
   nunca se ve una empresa, contacto u oportunidad que no sea de la instalación. */
$idx = $contenidos[$PUB . 'index.html'];
if (substr_count($idx, 'function seed(){') !== 1) { fwrite(STDERR, "index.html: no se encontró exactamente un «function seed(){»; no se puede quitar la cartera de ejemplo.\n"); exit(1); }
$vacio = "function crmVacio(){return{v:5,mode:'demo',lastBackup:'',plans:[],users:[{id:'u1',name:'Administrador',role:'admin',roleLabel:'Administrador'}],currentUser:'u1',companies:[],contacts:[],leads:[],opps:[],activities:[],tasks:[],offers:[],invoices:[],recepciones:[],config:configDefault(),audit:[],seq:{opp:0,offer:0,lead:0}}}\n";
$contenidos[$PUB . 'index.html'] = str_replace('function seed(){', $vacio . "function seed(){return crmVacio()}\nfunction seedEjemplos(){", $idx);

/* ---------- Despliegue directo (--instalar-en) ---------- */
if ($instalarEn !== null) {
    if ($actualizacion) { fwrite(STDERR, "--instalar-en ya es una actualización segura; no lleva --actualizacion.\n"); exit(1); }
    if ($instalarEn === '' || $instalarEn[0] !== '/' || !is_dir($instalarEn)) { fwrite(STDERR, "--instalar-en necesita la ruta completa de una carpeta que exista (p. ej. /home/usuario).\n"); exit(1); }
    $datosDest = "$instalarEn/{$PRIV}app/datos";
    $hayDatos = is_file("$datosDest/crm.json.php") || is_file("$datosDest/crm.db");
    $escritos = 0; $omitidos = [];
    foreach ($contenidos as $dest => $c) {
        if ($dest === 'LEEME-INSTALACION.txt') continue;
        $ruta = "$instalarEn/$dest";
        if ($dest === $PRIV . 'app/config.php' && is_file($ruta)) { $omitidos[] = $dest; continue; }               // la del servidor manda
        if (strpos($dest, $PRIV . 'app/datos/') === 0 && $dest !== $PRIV . 'app/datos/.htaccess' && ($hayDatos || is_file($ruta))) { $omitidos[] = $dest; continue; }   // nunca pisar datos
        if (!is_dir(dirname($ruta)) && !@mkdir(dirname($ruta), strpos($dest, '/datos') !== false ? 0750 : 0755, true)) { fwrite(STDERR, "No se pudo crear " . dirname($ruta) . "\n"); exit(1); }
        if (is_file($ruta) && file_get_contents($ruta) === $c) continue;
        $tmp = $ruta . '.nuevo-' . bin2hex(random_bytes(3));
        if (file_put_contents($tmp, $c) === false || !@chmod($tmp, 0644) || !rename($tmp, $ruta)) { @unlink($tmp); fwrite(STDERR, "No se pudo escribir $ruta\n"); exit(1); }
        $escritos++;
    }
    echo "Desplegado en $instalarEn: $escritos archivos actualizados (versión $version).\n";
    foreach ($omitidos as $o) echo "  sin tocar: $o\n";
    exit(0);
}

/* ---------- Zip ---------- */
if (!is_dir($salida) && !@mkdir($salida, 0755, true)) { fwrite(STDERR, "No se pudo crear la carpeta $salida\n"); exit(1); }
$nombre = 'crm-fs-cpanel-' . ($actualizacion ? 'actualizacion-' : '') . date('Ymd') . '-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $version) . '.zip';
$zipRuta = rtrim($salida, '/') . '/' . $nombre;
@unlink($zipRuta);
ksort($contenidos);
if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { fwrite(STDERR, "No se pudo crear $zipRuta\n"); exit(1); }
    $carpetas = [];
    foreach (array_keys($contenidos) as $dest) for ($d = dirname($dest); $d !== '.' && $d !== ''; $d = dirname($d)) $carpetas[$d] = true;
    ksort($carpetas);
    foreach (array_keys($carpetas) as $d) { $zip->addEmptyDir($d); $zip->setExternalAttributesName($d . '/', ZipArchive::OPSYS_UNIX, (040755 & 0xffff) << 16); }
    foreach ($contenidos as $dest => $c) {
        $zip->addFromString($dest, $c);
        $zip->setExternalAttributesName($dest, ZipArchive::OPSYS_UNIX, ((substr($dest, -3) === '.db' ? 0100600 : 0100644) & 0xffff) << 16);
    }
    $zip->close();
} else {
    // Sin la extensión zip de PHP: se usa el comando zip del sistema.
    $tmp = sys_get_temp_dir() . '/crm-fs-paquete-' . bin2hex(random_bytes(4));
    foreach ($contenidos as $dest => $c) { @mkdir(dirname("$tmp/$dest"), 0755, true); file_put_contents("$tmp/$dest", $c); }
    exec('cd ' . escapeshellarg($tmp) . ' && zip -qrX ' . escapeshellarg(realpath($salida) . '/' . $nombre) . ' . 2>&1', $o, $rc);
    exec('rm -rf ' . escapeshellarg($tmp));
    if ($rc !== 0) { fwrite(STDERR, "No hay extensión zip en PHP ni comando zip en el sistema.\n"); exit(1); }
}

echo "Paquete listo: $zipRuta\n";
echo "Carpeta pública: $publico/\n";
echo ($actualizacion ? "Tipo: actualización (sin config.php; no toca datos/)\n" : "Tipo: instalación nueva\n");
echo "Origen: " . ($ref !== null ? "$ref ($version)" : "carpeta actual ($version)") . "\n";
echo count($contenidos) . " archivos:\n";
foreach (array_keys($contenidos) as $d) echo "  $d\n";
if (!isset($hay['app/cuentas.php'])) echo "Aviso: esta versión no tiene cuentas por persona (app/cuentas.php); usa una sola clave en config.php.\n";
