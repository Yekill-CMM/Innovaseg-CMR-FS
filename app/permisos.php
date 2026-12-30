<?php
/* =========================================================================
   CRM FS - permisos por rol y equipo, aplicados en el servidor

   Quién ve qué (lo que no se puede ver nunca sale del servidor):
   - Empresas y contactos: compartidos, todos los ven.
   - Prospectos, planes, oportunidades, ofertas, tareas y actividades: por dueño
     (ownerId; en actividades userId, en tareas assigneeId). Facturas y actas van con
     el dueño de su oportunidad. Una actividad o tarea de otra persona sobre una
     oportunidad, prospecto u oferta que sí ves también se ve. La tarea no se puede
     editar; la actividad sí la actualiza quien tiene al dueño del registro en su alcance
     (sin cambiar su autor ni su registro: ver permEditaActividad).
   - Alcance: ejecutivo = lo suyo; subgerente = lo suyo y lo de su equipo;
     gerente = todo; administrador = nada (solo lleva las cuentas: no recibe ni cambia
     ningún dato comercial, tampoco empresas ni contactos).
   - Metas (config.targets): solo las de las personas del alcance. La meta del Excel
     de presupuesto (config.metas) y el resumen del último funnel (fxLast), solo
     el gerente.

   Quién cambia qué:
   - En lo que tiene dueño: lo de su alcance, y al crear o traspasar, solo hacia
     personas a las que puede asignar (ejecutivo: a sí mismo; subgerente: a su
     equipo; gerente: a cualquiera). Nunca hacia un administrador.
   - Empresas y contactos: cualquier persona los crea. Un ejecutivo no cambia los datos de una
     empresa que creó otra persona (pasa con grandes corporaciones, donde trabajan varios
     ejecutivos): en ella solo agrega contactos, sitios, prospectos y oportunidades. Tampoco
     cambia contactos que creó otra persona. Subgerente y gerente editan todo.
     Trazabilidad: el servidor anota createdBy al crear y updatedBy/updatedAt en cada cambio
     (la pantalla no puede cambiar esos campos), y «cambios» guarda la persona, el valor
     anterior y el nuevo. El responsable de la empresa (ownerId) solo lo cambia quien puede
     asignar a la persona nueva y a la anterior.
   - Funciones reservadas (cuentas, traspaso de cartera, configuración, iniciar y restaurar los
     datos, carga inicial, eliminar o fusionar empresas y contactos): ver PERM_FUNCIONES.
     Eliminar exige además que no haya historial (validarBajas), y la carga inicial es una
     sola vez por persona (cargaInicial).
   - Auditoría de la pantalla: solo se agregan movimientos, firmados por quien guarda.

   La pantalla sigue enviando su copia completa (la que ve). permAplicar compara esa
   copia con lo que esa persona veía, revisa cada alta, cambio y baja contra estas
   reglas y aplica el resultado sobre los datos completos, sin tocar lo que no ve.
   ========================================================================= */

const PERM_DUENO = ['leads' => 'ownerId', 'opps' => 'ownerId', 'offers' => 'ownerId', 'plans' => 'ownerId',
    'activities' => 'userId', 'tasks' => 'assigneeId', 'audit' => 'userId', 'invoices' => '', 'recepciones' => ''];
const PERM_COMPARTIDAS = ['companies', 'contacts'];
const PERM_PUBLICAS = ['fusiones'];
const PERM_NO_GUARDAR = ['users', 'currentUser'];
const PERM_DOC_TODOS = ['v', 'mode', 'lastBackup', 'savedAt', 'seq', 'config'];   // claves del documento que ve cualquier rol
const PERM_MAX_AUDIT = 2000;

/* Quién hace cada función reservada. Para cambiarla de manos basta con esta tabla: la pantalla recibe
   la lista de cada persona (yo.puede) y muestra lo que corresponde. «cuentas» la tiene además quien
   lleve la marca «También administra las cuentas». Las funciones que trabajan sobre datos comerciales
   (todas menos cuentas, respaldos y traspaso) solo sirven en roles que los ven: no dárselas al administrador. */
const PERM_FUNCIONES = [
    'cuentas'  => ['admin'],      // crear, editar, desactivar y reiniciar cuentas; roles, equipos y clave inicial común
    'respaldos' => ['admin'],     // generar y restaurar respaldos en el servidor, sin abrirlos ni descargarlos
    'traspaso' => ['gerente'],    // pasar la cartera de una persona a otra
    'config'   => ['gerente'],    // parámetros, metas y listas
    'datos'    => ['gerente'],    // iniciar el CRM, restaurar un respaldo, empezar de cero
    'carga'    => ['gerente'],    // carga inicial desde Excel
    'bajas'    => ['gerente'],    // eliminar, fusionar y recuperar empresas y contactos
    'avisos'   => ['gerente'],    // aviso cuando se crean o cambian cuentas de gerente
    'base'     => ['gerente'],    // descargar la base de datos completa (solo pantalla: trae lo que la persona ya ve)
];
function permPuede($u, $f) { return in_array($u->role, PERM_FUNCIONES[$f], true) || ($f === 'cuentas' && !empty($u->admin)); }
function permFunciones($u) { return array_values(array_filter(array_keys(PERM_FUNCIONES), function ($f) use ($u) { return permPuede($u, $f); })); }

class PermRechazo extends Exception {}

function permCopia($x) { return json_decode(json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); }
function permLista($o, $k) { return is_object($o) && isset($o->$k) && is_array($o->$k) ? $o->$k : []; }
function permTxt($o, $k) { return is_object($o) && isset($o->$k) && is_scalar($o->$k) ? (string) $o->$k : ''; }

/* Contexto de permisos de una persona. $u y $directorio vienen de ctaPublico / ctaDirectorio. */
function permCtx($u, $directorio) {
    $dir = []; foreach ($directorio as $x) $dir[$x->id] = $x;
    $todo = $u->role === 'gerente';
    $comercial = $u->role !== 'admin';   // el administrador no ve ni cambia datos comerciales
    $alc = null; $asign = null;
    if (!$todo) {
        if ($u->role === 'subgerente' && $u->equipo !== '') {
            $alc = []; $asign = [];
            foreach ($dir as $x) if ($x->equipo === $u->equipo) { $alc[$x->id] = 1; if ($x->activo) $asign[$x->id] = 1; }
        } else { $alc = [$u->id => 1]; $asign = [$u->id => 1]; }
        $alc[$u->id] = 1; $asign[$u->id] = 1;
    }
    if (!$comercial) { $alc = []; $asign = []; }
    return (object) ['u' => $u, 'id' => $u->id, 'dir' => $dir, 'todo' => $todo, 'comercial' => $comercial, 'puede' => array_fill_keys(permFunciones($u), true), 'avisos' => [],
        'alc' => $alc, 'asign' => $asign, 'sub' => $u->role === 'subgerente' && !$todo];
}
function permCtxPuede($ctx, $f) { return isset($ctx->puede[$f]); }
function permEnAlcance($ctx, $id) { return $ctx->alc === null || ($id !== '' && isset($ctx->alc[$id])); }
function permAsignable($ctx, $id) {
    if ($ctx->asign === null) return $id === '' || (isset($ctx->dir[$id]) && $ctx->dir[$id]->activo && $ctx->dir[$id]->role !== 'admin');
    return $id !== '' && isset($ctx->asign[$id]);
}

// Índices de los datos completos para resolver dueños (ofertas, facturas y actas por su oportunidad; vínculos de tareas y actividades)
function permIndice($d) {
    $i = ['opps' => [], 'leads' => [], 'offers' => []];
    foreach (['opps', 'leads', 'offers'] as $t) foreach (permLista($d, $t) as $x) if (is_object($x) && isset($x->id)) $i[$t][(string) $x->id] = $x;
    return $i;
}
function permDueno($tabla, $x, $idx) {
    if ($tabla === 'invoices' || $tabla === 'recepciones') { $o = $idx['opps'][permTxt($x, 'oppId')] ?? null; return $o ? permTxt($o, 'ownerId') : ''; }
    $k = PERM_DUENO[$tabla];
    $v = permTxt($x, $k);
    if ($v === '' && $tabla === 'offers') { $o = $idx['opps'][permTxt($x, 'oppId')] ?? null; if ($o) $v = permTxt($o, 'ownerId'); }
    return $v;
}
// Registro al que está vinculada una actividad o tarea (oportunidad, prospecto u oferta), o null
function permVinculo($x, $idx) {
    $m = ['opp' => 'opps', 'lead' => 'leads', 'offer' => 'offers'];
    $t = permTxt($x, 'entityType');
    if (!isset($m[$t])) return null;
    $r = $idx[$m[$t]][permTxt($x, 'entityId')] ?? null;
    return $r ? [$m[$t], $r] : null;
}
// ¿Puede ver este registro? (en lo compartido, siempre)
function permVe($ctx, $tabla, $x, $idx) {
    if (!$ctx->comercial) return false;
    if (in_array($tabla, PERM_COMPARTIDAS, true) || in_array($tabla, PERM_PUBLICAS, true)) return true;
    if (!isset(PERM_DUENO[$tabla])) return $ctx->alc === null;
    if ($ctx->alc === null) return true;
    if (permEnAlcance($ctx, permDueno($tabla, $x, $idx))) return true;
    if ($tabla === 'activities' || $tabla === 'tasks') { $v = permVinculo($x, $idx); return $v && permEnAlcance($ctx, permDueno($v[0], $v[1], $idx)); }
    return false;
}

/* ---------- Lectura: lo que esta persona puede ver ---------- */
function permVista($full, $ctx, $conUsuarios = true) {
    if (!is_object($full)) return $full;
    $idx = permIndice($full);
    $v = new stdClass();
    foreach ($ctx->comercial ? get_object_vars($full) : [] as $k => $val) {
        if (in_array($k, PERM_NO_GUARDAR, true)) continue;
        if (isset(PERM_DUENO[$k]) || in_array($k, PERM_COMPARTIDAS, true) || in_array($k, PERM_PUBLICAS, true)) {
            $v->$k = is_array($val) ? array_values(array_filter($val, function ($x) use ($ctx, $k, $idx) { return is_object($x) && permVe($ctx, $k, $x, $idx); })) : $val;
            continue;
        }
        if ($ctx->alc !== null && !in_array($k, PERM_DOC_TODOS, true)) continue;   // otras claves (fxLast, colecciones nuevas): solo el gerente
        $v->$k = $k === 'config' ? permConfigVista($val, $ctx) : $val;
    }
    $v = permCopia($v);
    if ($conUsuarios) {
        $v->users = array_values(array_map(function ($x) { return (object) ['id' => $x->id, 'name' => $x->name, 'role' => $x->role, 'roleLabel' => $x->roleLabel,
            'equipo' => $x->equipo, 'admin' => $x->admin, 'activo' => $x->activo]; }, $ctx->dir));
        $v->currentUser = $ctx->id;
    }
    return $v;
}
function permConfigVista($cfg, $ctx) {
    if (!is_object($cfg)) return $cfg;
    $c = permCopia($cfg);
    if ($ctx->alc !== null) {
        if (isset($c->targets) && is_object($c->targets)) foreach (array_keys(get_object_vars($c->targets)) as $id) if (!permEnAlcance($ctx, (string) $id)) unset($c->targets->$id);
        unset($c->metas);
    }
    return $c;
}
// Los ajustes (datos/ajustes.json.php) llevan la misma configuración: se filtran igual
function permAjustesVista($aj, $ctx) { return !$ctx->comercial ? null : (is_object($aj) ? permConfigVista($aj, $ctx) : $aj); }

/* ---------- Escritura ---------- */
function permNombre($tabla, $x) {
    foreach (['code', 'name', 'tradeName', 'legalName', 'title', 'entity'] as $k) if (permTxt($x, $k) !== '') return permTxt($x, $k);
    if (permTxt($x, 'firstName') !== '') return trim(permTxt($x, 'firstName') . ' ' . permTxt($x, 'lastName'));
    return permTxt($x, 'id');
}
const PERM_TABLAS = ['companies' => 'la empresa', 'contacts' => 'el contacto', 'leads' => 'el prospecto', 'opps' => 'la oportunidad', 'offers' => 'la oferta',
    'plans' => 'el plan', 'activities' => 'la actividad', 'tasks' => 'la tarea', 'invoices' => 'la factura', 'recepciones' => 'el acta de recepción'];
// Lo que no está permitido no se aplica (el servidor deja su versión) y queda como aviso para la pantalla
function permNo($ctx, $que, $tabla, $x, $extra = '') { $ctx->avisos[] = "No tienes permiso para $que " . (PERM_TABLAS[$tabla] ?? 'el registro') . ' «' . permNombre($tabla, $x) . "»$extra."; }

// Campos de trazabilidad de empresas y contactos: los pone el servidor
const PERM_TRAZA = ['createdBy', 'updatedBy', 'updatedAt'];
// ¿Puede cambiar esta empresa o contacto? Un ejecutivo, solo lo que creó; en una empresa ajena solo agrega sitios nuevos.
function permEditaCompartido($ctx, $tabla, $antes, $x) {
    if ($ctx->alc === null || $ctx->sub || permTxt($antes, 'createdBy') === $ctx->id) return true;
    if ($tabla !== 'companies') return false;
    $a = permCopia($antes); $b = permCopia($x);
    $sa = permLista($a, 'sites'); $sb = permLista($b, 'sites');
    if (count($sb) < count($sa) || json_encode(array_slice($sb, 0, count($sa))) !== json_encode($sa)) return false;   // los sitios que había no cambian
    unset($a->sites, $b->sites);
    return json_encode($a) === json_encode($b);
}
function permBorraCompartido($ctx, $x) { return permCtxPuede($ctx, 'bajas'); }
// Actividad que registró otra persona sobre un registro del alcance (oportunidad, prospecto u oferta): el dueño del
// registro, su subgerente y el gerente pueden actualizarla (resultado, próxima acción, descripción…), pero no cambiar
// quién la registró ni moverla a otro registro. Las de una empresa quedan solo para el autor y su alcance.
function permEditaActividad($ctx, $tabla, $antes, $x, $idx) {
    if ($tabla !== 'activities') return false;
    foreach (['userId', 'entityType', 'entityId', 'companyId'] as $c) if (permTxt($x, $c) !== permTxt($antes, $c)) return false;
    $v = permVinculo($antes, $idx);
    return $v && permEnAlcance($ctx, permDueno($v[0], $v[1], $idx));
}

/* Aplica sobre $full (datos completos) la copia $nuevo que envió la pantalla de esta persona.
   Devuelve los datos completos resultantes. Lo no permitido queda fuera y se anota en $ctx->avisos
   (la pantalla recibe esos avisos y vuelve a cargar su vista). Lanza PermRechazo si los datos vienen mal formados. */
function permAplicar($full, $nuevo, $ctx) {
    if (!$ctx->comercial) throw new PermRechazo('La cuenta de administrador solo lleva las cuentas: no guarda datos comerciales.');
    if (!is_object($nuevo)) throw new PermRechazo('Los datos enviados no tienen el formato del CRM.');
    $ctx->avisos = [];
    $full = is_object($full) ? permCopia($full) : new stdClass();
    $nuevo = permCopia($nuevo);
    $previo = permVista($full, $ctx, false);
    $idx = permIndice($full); $idxN = permIndice($nuevo);
    // el dueño de facturas, actas y ofertas sin dueño propio se resuelve con las oportunidades vigentes y las que llegan
    $idxAmbos = ['opps' => $idx['opps'] + $idxN['opps'], 'leads' => $idx['leads'] + $idxN['leads'], 'offers' => $idx['offers'] + $idxN['offers']];
    permReglasOpp($full, $nuevo, $ctx);
    $out = new stdClass();
    $claves = array_unique(array_merge(array_keys(get_object_vars($full)), array_keys(get_object_vars($nuevo))));
    foreach ($claves as $k) {
        if (in_array($k, PERM_NO_GUARDAR, true)) continue;
        $tiene = property_exists($nuevo, $k); $antes = property_exists($full, $k) ? $full->$k : null;
        $esCol = isset(PERM_DUENO[$k]) || in_array($k, PERM_COMPARTIDAS, true) || in_array($k, PERM_PUBLICAS, true);
        if ($esCol) {
            if (!$tiene || !is_array($nuevo->$k)) { if ($antes !== null) $out->$k = $antes; continue; }   // no vino: queda igual
            $out->$k = permFusionarLista($k, is_array($antes) ? $antes : [], permLista($previo, $k), $nuevo->$k, $ctx, $idxAmbos);
            continue;
        }
        // Claves del documento
        if ($k === 'cargaInicial') { $c = permCargas($antes, $tiene ? $nuevo->$k : null, $ctx); if ($c !== null) $out->$k = $c; continue; }
        if ($k === 'seq') { $out->seq = permSeq($antes, $tiene ? $nuevo->seq : null); continue; }
        if (permCtxPuede($ctx, 'config')) { if ($tiene) $out->$k = $nuevo->$k; continue; }                       // quien lleva la configuración: lo que envía
        if (in_array($k, ['savedAt', 'lastBackup'], true)) { if ($tiene) $out->$k = $nuevo->$k; elseif ($antes !== null) $out->$k = $antes; continue; }
        if ($k === 'v') { $out->v = max((int) $antes, $tiene ? (int) $nuevo->v : 0); continue; }
        if ($ctx->alc === null && !in_array($k, ['config', 'mode'], true)) { if ($tiene) $out->$k = $nuevo->$k; continue; }   // gerente: p. ej. fxLast al importar el funnel
        if ($antes !== null) $out->$k = $antes;   // el resto (configuración, modo…) no lo cambia: queda como estaba
    }
    if (isset($out->audit) && is_array($out->audit) && count($out->audit) > PERM_MAX_AUDIT) $out->audit = array_slice($out->audit, 0, PERM_MAX_AUDIT);
    return $out;
}
function permSeq($a, $b) {
    $o = is_object($a) ? permCopia($a) : new stdClass();
    if (is_object($b)) foreach (get_object_vars($b) as $k => $v) if (is_numeric($v)) $o->$k = max(isset($o->$k) && is_numeric($o->$k) ? $o->$k + 0 : 0, $v + 0);
    return $o;
}

function permFusionarLista($tabla, $full, $previo, $nuevo, $ctx, $idx) {
    $porId = function ($l) use ($tabla) { $m = []; foreach ($l as $x) { if (!is_object($x) || !isset($x->id) || (string) $x->id === '') throw new PermRechazo("Hay un registro sin id en $tabla."); $m[(string) $x->id] = $x; } return $m; };
    $F = $porId($full); $P = $porId($previo); $N = $porId($nuevo);
    if (count($N) !== count($nuevo)) throw new PermRechazo("Hay registros con el id repetido en $tabla.");
    $j = function ($x) { return json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); };
    $compartida = in_array($tabla, PERM_COMPARTIDAS, true);
    $soloAgregar = $tabla === 'audit' || in_array($tabla, PERM_PUBLICAS, true);
    $quitar = []; $reemplazo = []; $altas = [];
    // Bajas
    foreach ($P as $id => $x) if (!isset($N[$id])) {
        if ($soloAgregar) continue;   // la auditoría y las fusiones no se borran desde la pantalla
        $ok = $compartida ? permBorraCompartido($ctx, $F[$id]) : permEnAlcance($ctx, permDueno($tabla, $F[$id], $idx));
        if (!$ok) { permNo($ctx, 'eliminar', $tabla, $F[$id]); continue; }
        $quitar[$id] = 1;
    }
    // Cambios
    foreach ($N as $id => $x) if (isset($P[$id]) && $j($x) !== $j($P[$id])) {
        if ($soloAgregar) continue;
        $antes = $F[$id];
        if ($compartida) {
            foreach (PERM_TRAZA as $c) { if (isset($antes->$c)) $x->$c = $antes->$c; else unset($x->$c); }
            if ($j($x) === $j($antes)) continue;   // solo faltaban los campos de trazabilidad
            if (!permEditaCompartido($ctx, $tabla, $antes, $x)) { permNo($ctx, 'cambiar los datos de', $tabla, $antes, $tabla === 'companies' ? ' (la creó otra persona: puedes agregarle contactos, sitios, prospectos y oportunidades)' : ' (lo creó otra persona)'); continue; }
            if ($tabla === 'companies' && permTxt($x, 'ownerId') !== permTxt($antes, 'ownerId')
                && !(permAsignable($ctx, permTxt($x, 'ownerId')) && (permTxt($antes, 'ownerId') === '' || permEnAlcance($ctx, permTxt($antes, 'ownerId'))))) {
                permNo($ctx, 'cambiar el responsable de', $tabla, $antes); continue;
            }
            $x->updatedBy = $ctx->id; $x->updatedAt = date('c');
        } else {
            $da = permDueno($tabla, $antes, $idx); $dn = permDueno($tabla, $x, $idx);
            if (!permEnAlcance($ctx, $da) && !permEditaActividad($ctx, $tabla, $antes, $x, $idx)) { permNo($ctx, 'cambiar', $tabla, $antes); continue; }
            if ($dn !== $da && !permAsignable($ctx, $dn)) { permNo($ctx, $tabla === 'tasks' ? 'asignar a esa persona' : 'traspasar a esa persona', $tabla, $antes); continue; }
            if ($tabla === 'opps') {
                permNormalizaOpp($antes, $x);
                if (($falta = permOppIncompleta($antes, $x, $ctx)) !== '') { $ctx->avisos[] = 'No se guardó el cambio de la oportunidad «' . permNombre($tabla, $antes) . "»: $falta"; continue; }
                permCodProyAnotar($ctx, $antes, $x);
            }
        }
        $reemplazo[$id] = $x;
    }
    // Altas
    foreach ($N as $id => $x) if (!isset($P[$id])) {
        if (isset($F[$id])) {
            if (!$soloAgregar) permNo($ctx, 'crear', $tabla, $x, ' (choca con un registro que no ves)');
            continue;
        }
        if ($tabla === 'audit') { $x->userId = $ctx->id; }
        elseif (in_array($tabla, PERM_PUBLICAS, true)) { if (!permCtxPuede($ctx, 'bajas')) continue; }
        elseif ($compartida) { foreach (PERM_TRAZA as $c) unset($x->$c); $x->createdBy = permCtxPuede($ctx, 'carga') && $tabla === 'companies' && isset($ctx->dir[permTxt($x, 'carga')]) ? $x->carga : $ctx->id; }   // carga inicial: la empresa queda como creada por esa persona
        elseif (!permAsignable($ctx, permDueno($tabla, $x, $idx)) && !($ctx->alc === null && permDueno($tabla, $x, $idx) === '')) { permNo($ctx, 'crear', $tabla, $x); continue; }
        if ($tabla === 'opps') {
            permNormalizaOpp(null, $x);
            if (($falta = permOppIncompleta(null, $x, $ctx)) !== '') { $ctx->avisos[] = 'No se guardó la oportunidad nueva «' . permNombre($tabla, $x) . "»: $falta"; continue; }
            permCodProyAnotar($ctx, null, $x);
        }
        $altas[$id] = $x;
    }
    // Resultado: el orden de los datos completos, con las altas detrás del registro que las antecede en la pantalla
    $res = [];
    foreach ($full as $x) { $id = (string) $x->id; if (isset($quitar[$id])) continue; $res[] = isset($reemplazo[$id]) ? $reemplazo[$id] : $x; }
    if ($altas) {
        $pos = []; foreach ($res as $i => $x) $pos[(string) $x->id] = $i;
        $antes = null; $insertar = [];   // id anterior => [altas]
        foreach ($nuevo as $x) { $id = (string) $x->id; if (isset($altas[$id])) $insertar[$antes === null ? '' : $antes][] = $altas[$id]; elseif (isset($pos[$id])) $antes = $id; }
        $out = isset($insertar['']) ? $insertar[''] : [];
        foreach ($res as $x) { $out[] = $x; if (isset($insertar[(string) $x->id])) foreach ($insertar[(string) $x->id] as $a) $out[] = $a; }
        $res = $out;
    }
    return $res;
}

/* ---------- Oportunidades: campos de la planilla 2027 y reglas de etapa ----------
   Los campos van en x, con las claves y tipos de la planilla (X27_OPP en index.html). Moverla a Upside, a Booking o
   cerrarla sin venta exige sus datos, venga el cambio del Kanban, de la ficha o de otro cliente: sin ellos el servidor
   deja la versión que tenía y avisa. La etapa de la planilla y la probabilidad las pone el servidor según la etapa. */
const PERM_ETAPAS = ['identificada', 'calificada', 'levantamiento', 'ingenieria', 'oferta', 'seguimiento', 'negociacion', 'adjudicado', 'adjudicada'];
const PERM_PROB = ['oferta' => 10, 'seguimiento' => 30, 'negociacion' => 70, 'adjudicado' => 90, 'adjudicada' => 100];
const PERM_X_ETAPA = ['oferta' => 'Pipeline', 'seguimiento' => 'Upside', 'negociacion' => 'Forecast', 'adjudicado' => 'Adjudicado', 'adjudicada' => 'Booking'];
const PERM_ESTADOS = ['abierta', 'ganada', 'perdida'];
const PERM_CIERRES = ['No adjudicado', 'Desierto'];
const PERM_X = ['code' => 'txt', 'vertical' => 'txt', 'nombre' => 'txt', 'kam' => 'txt', 'tipoVenta' => 'txt', 'origen' => 'txt', 'etapa' => 'txt',
    'creada' => 'fecha', 'cambioEtapa' => 'fecha', 'mesCierre' => 'fecha', 'mesImpl' => 'fecha',
    'sf' => 'num', 'siGuardias' => 'num', 'siProyecto' => 'num', 'siMonitoreo' => 'num', 'siMant' => 'num', 'seOneShot' => 'num', 'seProyecto' => 'num', 'seMonitoreo' => 'num', 'seMant' => 'num',
    'mgeCot' => 'pct', 'adjMensual' => 'num', 'adjOneShot' => 'num', 'mgeAdj' => 'pct', 'chabCuota' => 'num', 'chabCuotas' => 'num', 'chabMge' => 'pct', 'duracion' => 'num',
    'motivoPerdida' => 'txt', 'competidor' => 'txt', 'linkPricing' => 'txt', 'obs' => 'txt', 'fechaPropuesta' => 'fecha'];
const PERM_FACTURA_VALE = ['Emitida', 'Pagada'];
function permFecha($v) { return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]); }
function permEstado($x) { return permTxt($x, 'status') === '' ? 'abierta' : permTxt($x, 'status'); }
function permX($x) { return is_object($x) && isset($x->x) && is_object($x->x) ? $x->x : null; }
function permNum($x, $k) { return isset($x->$k) && (is_int($x->$k) || is_float($x->$k)) ? $x->$k + 0 : 0; }
// '' si los campos de la planilla tienen el tipo que corresponde; si no, qué está mal
function permXInvalida($x) {
    foreach (get_object_vars($x) as $k => $v) {
        if (!isset(PERM_X[$k])) return "el campo «{$k}» no es de la planilla.";
        if ($v === '' || $v === null) continue;
        $t = PERM_X[$k];
        if ($t === 'txt') { if (!is_string($v) || mb_strlen($v) > 8000) return "el campo «{$k}» no es un texto válido."; }
        elseif ($t === 'fecha') { if (!permFecha($v)) return "el campo «{$k}» no es una fecha válida."; }
        elseif (!(is_int($v) || is_float($v)) || $v < 0 || ($t === 'pct' && $v > 1)) return $t === 'pct' ? "el campo «{$k}» debe ser un porcentaje entre 0 y 100." : "el campo «{$k}» debe ser un número positivo.";
    }
    return trim(permTxt($x, 'nombre')) === '' ? 'falta «Cliente / oportunidad».' : '';
}
// Código que asigna Presale (SSEE) u Oferta (SSFF), al inicio de Observaciones: 'Presale|ABC-123', o '' si no tiene
function permCodProy($x) {
    $obs = $x ? permTxt($x, 'obs') : '';
    if (!preg_match('/^\s*(Presale|Oferta)\s*\((?:SSEE|SSFF)\)\s*:\s*([^|\n]*?)\s*(?:\||\n|$)/iu', $obs, $m) || trim($m[2]) === '') return '';
    return ucfirst(strtolower($m[1])) . '|' . preg_replace('/\s+/u', ' ', mb_strtoupper(trim($m[2])));
}
// Deja en la oportunidad lo que decide el servidor: ID del Excel y marca de carga (no cambian), etapa de la planilla y probabilidad
function permNormalizaOpp($antes, $x) {
    $px = permX($x); if (!$px) return;
    $ax = $antes === null ? null : permX($antes);
    if ($antes !== null) {
        if (isset($antes->carga)) $x->carga = $antes->carga; else unset($x->carga);
        if ($ax && permTxt($ax, 'code') !== '') $px->code = $ax->code; else unset($px->code);
    } elseif (permTxt($x, 'carga') === '') unset($px->code);
    $st = permEstado($x); $et = permTxt($x, 'stage');
    if ($st === 'perdida') { $px->etapa = permTxt($x, 'cierre'); $x->prob = 0; if (permTxt($x, 'lossReason') !== '') $px->motivoPerdida = $x->lossReason; }
    elseif (isset(PERM_X_ETAPA[$et])) { $px->etapa = $st === 'ganada' ? 'Booking' : PERM_X_ETAPA[$et]; $x->prob = PERM_PROB[$et]; }
}
// Mantiene el índice de códigos con lo que se va aceptando en este mismo guardado
function permCodProyAnotar($ctx, $antes, $x) {
    $a = permCodProy(permX($antes)); $n = permCodProy(permX($x)); if ($a === $n) return;
    if ($a !== '' && ($ctx->codProy[$a] ?? '') === permTxt($x, 'id')) unset($ctx->codProy[$a]);
    if ($n !== '') $ctx->codProy[$n] = permTxt($x, 'id');
}
// '' si está bien; si no, qué falta. $antes = null en un alta.
function permOppIncompleta($antes, $x, $ctx = null) {
    $st = permEstado($x); $stA = $antes === null ? null : permEstado($antes);
    $et = permTxt($x, 'stage'); $etA = $antes === null ? null : permTxt($antes, 'stage');
    $px = permX($x); $ax = $antes === null ? null : permX($antes);
    if ($ax && !$px) return 'no se pueden quitar los campos de la planilla.';
    if ($et !== '' && $et !== $etA && !in_array($et, PERM_ETAPAS, true)) return 'la etapa «' . $et . '» no existe.';
    if ($st !== $stA && !in_array($st, PERM_ESTADOS, true)) return 'el estado «' . $st . '» no existe.';
    if ($px && json_encode($px) !== json_encode($ax) && ($m = permXInvalida($px)) !== '') return $m;
    if ($px && $st === 'perdida' && !in_array(permTxt($x, 'cierre'), PERM_CIERRES, true)) return 'para cerrarla sin venta indica si fue «No adjudicado» o «Desierto».';
    if ($px && $st === 'abierta' && $et === 'adjudicada') return 'para pasar a Booking faltan sus datos.';
    // Carga inicial: solo quien tiene la función «carga» y una vez por persona. Entra como viene en el Excel; lo que falte queda en «Faltan datos».
    if ($antes === null && permTxt($x, 'carga') !== '') {
        if (!$ctx || !permCtxPuede($ctx, 'carga')) return 'la carga inicial la hace el gerente.';
        if (isset($ctx->cargados[permTxt($x, 'ownerId')])) return 'a esa persona ya se le hizo la carga inicial.';
        if ($st === 'ganada' && $et !== 'adjudicada') return 'una oportunidad ganada va en Booking.';
        return '';
    }
    if ($stA === 'ganada' && $st !== 'ganada' && $ctx && isset($ctx->facturadas[permTxt($x, 'id')])) return 'tiene facturas emitidas o pagadas, así que no puede salir de Booking.';
    // El código del proyecto no se repite. No se dice en cuál está: puede ser de alguien que esta persona no ve.
    $cod = permCodProy($px);
    if ($cod !== '' && $cod !== permCodProy($ax) && $ctx && isset($ctx->codProy[$cod]) && $ctx->codProy[$cod] !== permTxt($x, 'id'))
        return 'el código ' . str_replace('|', ' ', $cod) . ' ya lo usa otra oportunidad.';
    // Upside es la oferta entregada: exige la fecha (lo que viene del modelo anterior se completa después)
    if ($px && $st === 'abierta' && $et === 'seguimiento' && ($antes === null || ($ax && $etA === 'oferta')) && !permFecha(permTxt($px, 'fechaPropuesta')))
        return 'para pasar a Upside falta la fecha en que se envió la propuesta.';
    if ($st === $stA) return '';
    if ($st === 'ganada') {
        if ($et !== 'adjudicada') return 'una oportunidad ganada va en Booking.';
        if (!permFecha(permTxt($x, 'wonAt'))) return 'para pasar a Booking falta la fecha de adjudicación.';
        if (trim(permTxt($x, 'wonDoc')) === '') return 'para pasar a Booking falta el contrato u orden de compra.';
        if ($px && !(permNum($px, 'adjMensual') + permNum($px, 'adjOneShot') > 0)) return 'para pasar a Booking falta el monto adjudicado.';
    }
    if ($st === 'perdida') {
        if (trim(permTxt($x, 'lossReason')) === '') return 'para cerrarla sin venta falta el motivo.';
        if (mb_strlen(trim(permTxt($x, 'lossComment'))) < 10) return 'para cerrarla sin venta falta el comentario (qué pasó, al menos 10 caracteres).';
    }
    return '';
}
// Lo que las reglas de oportunidades miran en los datos completos: personas ya cargadas, Booking facturados y códigos de proyecto
function permReglasOpp($full, $nuevo, $ctx) {
    $ctx->cargados = isset($full->cargaInicial) && is_object($full->cargaInicial) ? array_fill_keys(array_map('strval', array_keys(get_object_vars($full->cargaInicial))), 1) : [];
    $N = []; foreach (permLista($nuevo, 'invoices') as $i) if (is_object($i)) $N[permTxt($i, 'id')] = $i;
    $ctx->facturadas = [];
    foreach (permLista($full, 'invoices') as $i) {
        if (!is_object($i) || !in_array(permTxt($i, 'status'), PERM_FACTURA_VALE, true)) continue;
        $n = $N[permTxt($i, 'id')] ?? null;   // si en este mismo guardado se anula, ya no cuenta
        if ($n && permEnAlcance($ctx, permDueno('invoices', $i, permIndice($full))) && !in_array(permTxt($n, 'status'), PERM_FACTURA_VALE, true)) continue;
        $ctx->facturadas[permTxt($i, 'oppId')] = 1;
    }
    $ctx->codProy = [];
    foreach (permLista($full, 'opps') as $o) if (is_object($o) && ($c = permCodProy(permX($o))) !== '') $ctx->codProy[$c] = permTxt($o, 'id');
}
// Registro de cargas iniciales: solo lo agrega quien puede hacerlas y lo hecho no se cambia ni se borra
function permCargas($antes, $nuevo, $ctx) {
    $o = is_object($antes) ? permCopia($antes) : new stdClass();
    if (permCtxPuede($ctx, 'carga') && is_object($nuevo)) foreach (get_object_vars($nuevo) as $id => $v) if (!isset($o->$id) && isset($ctx->dir[$id]) && is_object($v)) { $v->by = $ctx->id; $o->$id = $v; }
    return get_object_vars($o) ? $o : null;
}

// ¿Puede ver el historial de este registro (vigente o eliminado)? $datos = sus últimos datos
function permVeRegistro($ctx, $full, $tabla, $datos) {
    if (!$ctx->comercial) return false;
    if ($ctx->alc === null) return true;
    if (!is_object($datos)) return false;
    if ($tabla === 'doc' || $tabla === 'audit') return false;
    return permVe($ctx, $tabla, $datos, permIndice($full));
}
// ¿Puede recuperar este registro eliminado?
function permRecupera($ctx, $full, $tabla, $datos) {
    if (!$ctx->comercial) return false;
    if (permCtxPuede($ctx, 'bajas') && $ctx->alc === null) return true;
    if (!is_object($datos) || !isset(PERM_TABLAS[$tabla])) return false;
    if (in_array($tabla, PERM_COMPARTIDAS, true)) return permCtxPuede($ctx, 'bajas');
    return permEnAlcance($ctx, permDueno($tabla, $datos, permIndice($full)));
}
