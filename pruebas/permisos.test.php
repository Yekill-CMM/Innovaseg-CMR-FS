<?php
// Permisos por rol y equipo (app/permisos.php), sin servidor: qué ve cada persona y qué puede cambiar.
// Uso: php permisos.test.php ../app
require realpath($argv[1]) . '/permisos.php';
require __DIR__ . '/equipo-prueba.php';
$fallas = 0;
$ok = function ($c, $m) use (&$fallas) { echo ($c ? '  ✓ ' : '  ✗ ') . $m . "\n"; if (!$c) $fallas++; };
$DIR = directorioPrueba();
$ctx = function ($id) use ($DIR) { foreach ($DIR as $u) if ($u->id === $id) return permCtx($u, $DIR); };
$ids = function ($l) { $a = array_map(function ($x) { return $x->id; }, $l); sort($a); return $a; };
$por = function ($l, $id) { foreach ($l as $x) if ($x->id === $id) return $x; return null; };
$full = datosPrueba();
$TODOS = array_column(EQUIPO_PRUEBA, 0);

echo "1. Lo que ve cada persona (y que nada más sale del servidor)\n";
$malos = [];
foreach (array_diff($TODOS, ['ad']) as $quien) {
    $v = permVista($full, $ctx($quien)); $json = json_encode($v, JSON_UNESCAPED_UNICODE);
    $alc = alcancePrueba($quien);
    foreach ($TODOS as $duenio) {
        $debe = in_array($duenio, $alc, true); $esta = strpos($json, "marca-$duenio\"") !== false || strpos($json, "marca-$duenio ") !== false || strpos($json, "marca-$duenio") !== false;
        if ($debe !== $esta) $malos[] = "$quien " . ($debe ? 'no ve' : 've') . " lo de $duenio";
    }
    $esp = function ($pref) use ($alc) { $a = array_map(function ($u) use ($pref) { return $pref . $u; }, $alc); sort($a); return $a; };
    foreach (['leads' => 'L_', 'opps' => 'O_', 'offers' => 'F_', 'invoices' => 'I_', 'recepciones' => 'R_', 'plans' => 'P_', 'tasks' => 'T_', 'audit' => 'AU_'] as $t => $p)
        if ($ids($v->$t) !== $esp($p)) $malos[] = "$quien: $t = " . implode(',', $ids($v->$t));
    $acts = $esp('A_'); if (in_array('eN1', $alc, true)) { $acts[] = 'A_sN_en_eN1'; sort($acts); }
    if ($ids($v->activities) !== $acts) $malos[] = "$quien: actividades = " . implode(',', $ids($v->activities));
    if ($ids($v->companies) !== ['C1', 'C2', 'C3'] || $ids($v->contacts) !== ['K1', 'K2']) $malos[] = "$quien no ve todas las empresas y contactos";
    $tg = array_keys(get_object_vars($v->config->targets)); sort($tg); $alcS = $alc; sort($alcS);
    if ($tg !== $alcS) $malos[] = "$quien ve las metas de " . implode(',', $tg);
    $todo = ALCANCE_PRUEBA[$quien] ?? null;
    if (($todo === '*') !== isset($v->config->metas) || ($todo === '*') !== isset($v->fxLast)) $malos[] = "$quien: meta del presupuesto o funnel completo mal filtrados";
    if ($v->currentUser !== $quien || count($v->users) !== 12) $malos[] = "$quien: usuario de la sesión o directorio";
}
$ok(!$malos, 'las 11 cuentas comerciales ven exactamente su alcance en prospectos, oportunidades, ofertas, facturas, actas, planes, tareas, actividades, auditoría y metas' . ($malos ? ': ' . implode(' | ', array_slice($malos, 0, 6)) : ''));
$v = permVista($full, $ctx('ad'));
$ok(array_keys(get_object_vars($v)) === ['users', 'currentUser'] && permAjustesVista($full->config, $ctx('ad')) === null, 'el administrador no recibe nada comercial: ni empresas, ni contactos, ni configuración');
$f = function ($id) use ($ctx) { return implode(',', array_keys($ctx($id)->puede)); };
$ok($f('ad') === 'cuentas,respaldos' && $f('g1') === 'traspaso,config,datos,carga,bajas,avisos,base' && $f('sN') === '' && $f('eN1') === '', 'funciones reservadas: cuentas y respaldos al administrador, el resto al gerente');
$ok(!array_filter(PERM_FUNCIONES, function ($r) { return !$r; }), 'ninguna función queda sin responsable');
$mixto = function ($id) use ($DIR) { foreach ($DIR as $u) if ($u->id === $id) { $u = clone $u; $u->admin = true; return permCtx($u, $DIR); } };
$ok(isset($mixto('g1')->puede['cuentas'], $mixto('g1')->puede['config']) && array_keys($mixto('eN1')->puede) === ['cuentas'] && json_encode(permVista($full, $mixto('eN1'))->opps) === json_encode(permVista($full, $ctx('eN1'))->opps), 'la marca «También administra las cuentas» suma solo eso: no amplía lo que la persona ve');
$v = permVista($full, $ctx('eN1'));
$ok((bool) $por($v->activities, 'A_sN_en_eN1') && !$por(permVista($full, $ctx('eN2'))->activities, 'A_sN_en_eN1'), 'una gestión de la subgerente sobre la oportunidad de Paula la ve Paula, no Tomás');
$ok(!isset($v->fxLast) && !isset($v->config->metas) && isset($v->config->uf), 'un ejecutivo no recibe el funnel completo ni la meta del presupuesto, sí los parámetros');
$aj = permAjustesVista($full->config, $ctx('eS2'));
$ok(array_keys(get_object_vars($aj->targets)) === ['eS2'], 'los ajustes del servidor también salen filtrados (metas)');

// Guarda como $quien: parte de su vista, aplica $f y devuelve [datos completos nuevos, avisos]
$guardar = function ($quien, $f, $base = null) use ($ctx, &$full) {
    $c = $ctx($quien); $v = permVista($base ?: $full, $c); $f($v);
    $n = permAplicar($base ?: $full, $v, $c);
    return [$n, $c->avisos];
};

echo "2. Ejecutivo\n";
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->opps, 'O_eN1')->prob = 70; });
$ok($por($n->opps, 'O_eN1')->prob === 70 && !$av, 'cambia su oportunidad (probabilidad)');
$ok(count($n->opps) === 12 && count($n->tasks) === 12 && count($n->leads) === 12, 'lo que no ve queda intacto en los datos completos');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->opps, 'O_eN1')->ownerId = 'eN2'; });
$ok($por($n->opps, 'O_eN1')->ownerId === 'eN1' && count($av) === 1, 'no traspasa su oportunidad a otro ejecutivo (queda aviso)');
[$n, $av] = $guardar('eN1', function ($v) { $v->opps[] = (object) ['id' => 'O_eN2', 'name' => 'pisada', 'ownerId' => 'eN1']; });
$ok(strpos($por($n->opps, 'O_eN2')->name, 'marca-eN2') !== false && $av, 'no puede pisar un registro que no ve usando su id');
[$n, $av] = $guardar('eN1', function ($v) { $v->leads[] = (object) ['id' => 'Lnuevo', 'name' => 'Nuevo', 'ownerId' => 'eN1', 'companyId' => 'C1']; $v->leads[] = (object) ['id' => 'Lajeno', 'name' => 'Ajeno', 'ownerId' => 'eN2']; });
$ok((bool) $por($n->leads, 'Lnuevo') && !$por($n->leads, 'Lajeno') && count($av) === 1, 'crea prospectos a su nombre, no a nombre de otro');
[$n, $av] = $guardar('eN1', function ($v) { $v->tasks[] = (object) ['id' => 'Tx', 'title' => 'Para Tomás', 'assigneeId' => 'eN2', 'status' => 'Pendiente']; });
$ok(!$por($n->tasks, 'Tx') && $av, 'no asigna tareas a otra persona');
[$n, $av] = $guardar('eN1', function ($v) { $v->tasks = array_values(array_filter($v->tasks, function ($t) { return $t->id !== 'T_eN1'; })); });
$ok(!$por($n->tasks, 'T_eN1') && count($n->tasks) === 11 && !$av, 'elimina su tarea sin tocar las demás');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->activities, 'A_sN_en_eN1')->result = 'Esperando respuesta'; });
$ok($por($n->activities, 'A_sN_en_eN1')->result === 'Esperando respuesta' && !$av, 'actualiza el resultado de la gestión que su subgerente registró en su oportunidad');
[$n, $av] = $guardar('eN1', function ($v) { $v->activities = array_values(array_filter($v->activities, function ($a) { return $a->id !== 'A_sN_en_eN1'; })); });
$ok((bool) $por($n->activities, 'A_sN_en_eN1') && $av, 'ni la elimina');
[$n, $av] = $guardar('eN1', function ($v) { $v->invoices[] = (object) ['id' => 'Inueva', 'oppId' => 'O_eN1', 'name' => 'Factura 2']; $v->invoices[] = (object) ['id' => 'Iajena', 'oppId' => 'O_eN2', 'name' => 'Factura ajena']; });
$ok((bool) $por($n->invoices, 'Inueva') && !$por($n->invoices, 'Iajena'), 'registra facturas solo en sus oportunidades');

echo "3. Empresas y contactos (compartidos, con trazabilidad)\n";
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->companies, 'C1')->tradeName = 'Eólica Norte (editada)'; $por($v->contacts, 'K1')->phone = '+56 9 1111 1111'; });
$ok($por($n->companies, 'C1')->tradeName === 'Eólica Norte (editada)' && $por($n->contacts, 'K1')->phone && !$av, 'un ejecutivo edita la empresa y el contacto que creó');
$ok($por($n->companies, 'C1')->updatedBy === 'eN1' && $por($n->contacts, 'K1')->updatedBy === 'eN1' && !empty($por($n->companies, 'C1')->updatedAt), 'queda anotado quién lo cambió y cuándo (updatedBy, updatedAt)');
$ok($por($n->contacts, 'K1')->createdBy === 'eN1' && !isset($por($n->companies, 'C2')->updatedBy), 'se conserva quién lo creó y lo que no cambió no se marca');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->companies, 'C2')->tradeName = 'Cambiada'; $por($v->contacts, 'K2')->lastName = 'Cambiado'; });
$ok($por($n->companies, 'C2')->tradeName === 'Puerto Austral' && $por($n->contacts, 'K2')->lastName === 'Gómez' && count($av) === 2, 'no cambia los datos de una empresa ni de un contacto que creó otra persona (p. ej. una gran corporación)');
[$n, $av] = $guardar('eN1', function ($v) {
    $v->contacts[] = (object) ['id' => 'K8', 'firstName' => 'Pedro', 'lastName' => 'Soto', 'companyId' => 'C2'];
    $v->leads[] = (object) ['id' => 'L8', 'name' => 'Nuevo en Puerto Austral', 'companyId' => 'C2', 'contactId' => 'K8', 'ownerId' => 'eN1'];
    $v->opps[] = (object) ['id' => 'O8', 'name' => 'Oportunidad en Puerto Austral', 'companyId' => 'C2', 'contactIds' => ['K8'], 'ownerId' => 'eN1'];
    foreach ($v->companies as $c) if ($c->id === 'C2') $c->sites[] = (object) ['id' => 'C2s9', 'name' => 'Terminal norte'];
});
$ok($por($n->contacts, 'K8')->createdBy === 'eN1' && (bool) $por($n->leads, 'L8') && (bool) $por($n->opps, 'O8') && !$av, 'en esa empresa sí agrega contactos, prospectos y oportunidades a su nombre');
$ok(count($por($n->companies, 'C2')->sites) === 1 && $por($n->companies, 'C2')->updatedBy === 'eN1', 'y sitios nuevos (queda anotado quién los agregó)');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->companies, 'C2')->sites[] = (object) ['id' => 'x', 'name' => 'y']; $por($v->companies, 'C2')->notes = 'z'; });
$ok(!$por($n->companies, 'C2')->sites && $av, 'pero no aprovecha un sitio nuevo para cambiar otros datos');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $por($v->companies, 'C2')->tradeName = 'Puerto Austral SA'; $por($v->contacts, 'K2')->phone = '+56 2 2222 2222'; });
$ok($por($n->companies, 'C2')->tradeName === 'Puerto Austral SA' && $por($n->contacts, 'K2')->phone && $por($n->companies, 'C2')->updatedBy === 'sN' && !$av, 'el subgerente edita cualquier empresa y contacto');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $c = $por($v->companies, 'C1'); $c->tradeName = 'x'; $c->createdBy = 'sN'; $c->updatedBy = 'g1'; $c->updatedAt = '2020-01-01'; });
$ok($por($n->companies, 'C1')->createdBy === 'eN1' && $por($n->companies, 'C1')->updatedBy === 'sN' && $por($n->companies, 'C1')->updatedAt !== '2020-01-01', 'la pantalla no puede falsificar los campos de trazabilidad');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->companies, 'C1')->ownerId = 'eN3'; });
$ok($por($n->companies, 'C1')->ownerId === 'eN1' && $av, 'no cambia el responsable de la empresa a otra persona');
[$n, $av] = $guardar('eN1', function ($v) { $v->companies[] = (object) ['id' => 'C9', 'legalName' => 'Nueva SpA', 'createdBy' => 'g1', 'updatedBy' => 'g1']; $v->contacts[] = (object) ['id' => 'K9', 'firstName' => 'Rosa', 'lastName' => 'Díaz', 'companyId' => 'C9']; });
$ok($por($n->companies, 'C9')->createdBy === 'eN1' && !isset($por($n->companies, 'C9')->updatedBy) && $por($n->contacts, 'K9')->createdBy === 'eN1', 'lo que crea queda a su nombre (createdBy lo pone el servidor, no la pantalla)');
[$n2, $av] = $guardar('eN1', function ($v) use ($por) { unset($por($v->companies, 'C9')->createdBy); $por($v->companies, 'C9')->city = 'Antofagasta'; }, $n);
$ok($por($n2->companies, 'C9')->createdBy === 'eN1' && $por($n2->companies, 'C9')->city === 'Antofagasta', 'y se conserva aunque la pantalla no lo mande: quien la creó la sigue editando');
[$n3, $av] = $guardar('eN2', function ($v) use ($por) { $por($v->companies, 'C9')->city = 'Calama'; }, $n2);
$ok($por($n3->companies, 'C9')->city === 'Antofagasta' && $av, 'otro ejecutivo ya no la cambia');
[$n, $av] = $guardar('eN1', function ($v) { $v->companies = array_values(array_filter($v->companies, function ($c) { return $c->id !== 'C1'; })); $v->contacts = array_values(array_filter($v->contacts, function ($c) { return $c->id !== 'K1'; })); });
$ok((bool) $por($n->companies, 'C1') && (bool) $por($n->contacts, 'K1') && count($av) === 2, 'ni quien la creó elimina una empresa o un contacto');
{ [$n, $av] = $guardar('sN', function ($v) { $v->companies = array_values(array_filter($v->companies, function ($c) { return $c->id !== 'C3'; })); }); }
$ok((bool) $por($n->companies, 'C3'), 'tampoco el subgerente');
[$n, $av] = $guardar('g1', function ($v) { $v->companies = array_values(array_filter($v->companies, function ($c) { return $c->id !== 'C1'; })); });
$ok(!$por($n->companies, 'C1') && !$av, 'solo el gerente (la regla de historial la revisa validarBajas aparte)');
[$n, $av] = $guardar('eN1', function ($v) { $v->fusiones[] = (object) ['id' => 'fu1', 'tabla' => 'companies', 'de' => 'C2', 'a' => 'C1']; });
$ok(!$n->fusiones, 'y solo el gerente fusiona');

echo "4. Subgerente\n";
[$n, $av] = $guardar('sN', function ($v) use ($por) { $por($v->opps, 'O_eN1')->ownerId = 'eN2'; $por($v->opps, 'O_eN3')->prob = 90; });
$ok($por($n->opps, 'O_eN1')->ownerId === 'eN2' && $por($n->opps, 'O_eN3')->prob === 90 && !$av, 'traspasa y edita oportunidades de su equipo');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $por($v->opps, 'O_eN1')->ownerId = 'eS1'; });
$ok($por($n->opps, 'O_eN1')->ownerId === 'eN1' && $av, 'no las traspasa a otra subgerencia');
[$n, $av] = $guardar('sN', function ($v) { $v->tasks[] = (object) ['id' => 'Tsub', 'title' => 'Llamar', 'assigneeId' => 'eN3', 'status' => 'Pendiente']; $v->tasks[] = (object) ['id' => 'Tsur', 'title' => 'x', 'assigneeId' => 'eS1', 'status' => 'Pendiente']; });
$ok((bool) $por($n->tasks, 'Tsub') && !$por($n->tasks, 'Tsur'), 'asigna tareas a su equipo, no a otro');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $por($v->companies, 'C2')->notes = 'ok'; });
$ok(($por($n->companies, 'C2')->notes ?? '') === 'ok', 'edita cualquier empresa');
[$n, $av] = $guardar('sN', function ($v) { $v->config->uf = 1; $v->mode = 'demo'; });
$ok($n->config->uf === 39000 && $n->mode === 'real', 'no cambia la configuración ni el modo');

echo "5. Gerente y administrador\n";
[$n, $av] = $guardar('g1', function ($v) use ($por) { $por($v->opps, 'O_eS4')->prob = 10; $por($v->leads, 'L_eN4')->ownerId = 'eS3'; $v->fxLast = (object) ['at' => '2026-11-25']; });
$ok($por($n->opps, 'O_eS4')->prob === 10 && $por($n->leads, 'L_eN4')->ownerId === 'eS3' && $n->fxLast->at === '2026-11-25' && !$av, 'el gerente cambia y traspasa en todas las subgerencias e importa el funnel');
$err = ''; try { $guardar('ad', function ($v) { $v->config = (object) ['uf' => 1]; $v->companies = []; }); } catch (PermRechazo $e) { $err = $e->getMessage(); }
$ok($err !== '', 'el administrador no guarda nada: «' . $err . '»');
[$n, $av] = $guardar('g1', function ($v) use ($por) { $por($v->opps, 'O_eN1')->ownerId = 'ad'; });
$ok($por($n->opps, 'O_eN1')->ownerId === 'eN1' && $av, 'y nadie le asigna cartera');
[$n, $av] = $guardar('g1', function ($v) { $v->config->uf = 41000; $v->config->targets->eN1 = 5; });
$ok($n->config->uf === 41000 && $n->config->targets->eN1 === 5 && count((array) $n->config->targets) === 12, 'el gerente cambia la configuración y las metas');

echo "6. Auditoría, contadores y orden\n";
[$n, $av] = $guardar('eN1', function ($v) { array_unshift($v->audit, (object) ['id' => 'AUn', 'userId' => 'g1', 'entity' => 'x']); array_pop($v->audit); });
$ok($por($n->audit, 'AUn')->userId === 'eN1' && count($n->audit) === 13 && $n->audit[0]->id === 'AUn', 'la auditoría solo suma movimientos, firmados por quien guarda (no se borran ni se falsifican)');
[$n, $av] = $guardar('eN1', function ($v) { $v->seq->opp = 4; $v->seq->lead = 25; });
$ok($n->seq->opp === 10 && $n->seq->lead === 25, 'los contadores de códigos nunca retroceden');
[$n, $av] = $guardar('eN1', function ($v) { array_unshift($v->tasks, (object) ['id' => 'Tprimera', 'title' => 'a', 'assigneeId' => 'eN1', 'status' => 'Pendiente']); });
$ok($n->tasks[0]->id === 'Tprimera' && $ids($n->tasks) === $ids(array_merge($full->tasks, [(object) ['id' => 'Tprimera']])), 'un alta al inicio de la lista queda al inicio, sin mover lo demás');
[$n, $av] = $guardar('eN1', function ($v) { unset($v->opps); $v->users = []; $v->currentUser = 'ad'; });
$ok(count($n->opps) === 12 && !isset($n->users) && !isset($n->currentUser), 'una lista que no viene queda igual; los usuarios y la persona de la sesión nunca se guardan');
$err = '';
try { $guardar('eN1', function ($v) { $v->leads[] = (object) ['name' => 'sin id']; }); } catch (PermRechazo $e) { $err = $e->getMessage(); }
$ok($err !== '', 'datos mal formados (registro sin id) se rechazan: «' . $err . '»');

echo "7. Actividades editables (resultado y próxima acción que se actualizan después)\n";
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $a = $por($v->activities, 'A_sN_en_eN1'); $a->userId = 'eN1'; });
$ok($por($n->activities, 'A_sN_en_eN1')->userId === 'sN' && $av, 'el dueño de la oportunidad no cambia quién registró la gestión');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $a = $por($v->activities, 'A_sN_en_eN1'); $a->entityId = 'O_eN2'; $a->desc = 'movida'; });
$ok($por($n->activities, 'A_sN_en_eN1')->entityId === 'O_eN1' && $av, 'ni la mueve a otro registro');
[$n, $av] = $guardar('eN2', function ($v) use ($por) { $v->activities[] = (object) ['id' => 'A_eN1', 'userId' => 'eN1', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'desc' => 'pisada', 'result' => 'x']; });
$ok($por($n->activities, 'A_eN1')->desc !== 'pisada' && $av, 'un ejecutivo no edita la actividad de otro ejecutivo');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $a = $por($v->activities, 'A_eN1'); $a->result = 'Respondió'; $a->nextAction = 'Visita'; $a->nextActionDate = '2026-12-05';
    $a->hist = [(object) ['at' => '2026-11-26', 'result' => '', 'by' => 'sN']]; $por($v->tasks, 'T_eN1')->due = '2026-12-05'; });
$ok($por($n->activities, 'A_eN1')->result === 'Respondió' && count($por($n->activities, 'A_eN1')->hist) === 1 && !$av, 'la subgerente actualiza la actividad de un ejecutivo de su equipo, con historial');
$ok($por($n->tasks, 'T_eN1')->due === '2026-12-05' && $por($n->tasks, 'T_eN1')->assigneeId === 'eN1', 'y corre su tarea de seguimiento, que conserva su responsable');
[$n, $av] = $guardar('sS', function ($v) use ($por) { $v->activities[] = (object) ['id' => 'A_eN1', 'userId' => 'eN1', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'result' => 'otra subgerencia']; });
$ok(($por($n->activities, 'A_eN1')->result ?? '') !== 'otra subgerencia' && $av, 'la subgerente de otro equipo no la edita');
$b = permCopia($full); $b->tasks[] = (object) ['id' => 'T_sN_en_eN1', 'title' => 'Seguimiento de sN', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'assigneeId' => 'sN', 'status' => 'Pendiente', 'due' => '2026-12-01'];
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->tasks, 'T_sN_en_eN1')->due = '2026-12-20'; }, $b);
$ok($por($n->tasks, 'T_sN_en_eN1')->due === '2026-12-01' && $av, 'el ejecutivo no corre una tarea que es de su subgerente');
[$n, $av] = $guardar('g1', function ($v) use ($por) { $por($v->activities, 'A_eS3')->desc = 'Corregida por gerencia'; });
$ok($por($n->activities, 'A_eS3')->desc === 'Corregida por gerencia' && !$av, 'el gerente edita cualquier actividad');
$b = permCopia($full); $b->activities[] = (object) ['id' => 'A_eN2_emp', 'userId' => 'eN2', 'entityType' => 'company', 'entityId' => 'C1', 'companyId' => 'C1', 'type' => 'Visita a terreno', 'desc' => 'Visita', 'date' => '2026-11-22'];
$ok(!$por(permVista($b, $ctx('eN1'))->activities, 'A_eN2_emp') && (bool) $por(permVista($b, $ctx('sN'))->activities, 'A_eN2_emp'), 'en una empresa compartida el ejecutivo no ve las gestiones de otro (la subgerente sí)');
[$n, $av] = $guardar('eN1', function ($v) { $v->activities[] = (object) ['id' => 'A_eN2_emp', 'userId' => 'eN2', 'entityType' => 'company', 'entityId' => 'C1', 'companyId' => 'C1', 'desc' => 'pisada']; }, $b);
$ok($por($n->activities, 'A_eN2_emp')->desc === 'Visita' && $av, 'ni la puede pisar');

echo "8. Historial y recuperación\n";
$ok(permVeRegistro($ctx('eN1'), $full, 'opps', $por($full->opps, 'O_eN1')) && !permVeRegistro($ctx('eN1'), $full, 'opps', $por($full->opps, 'O_eN2')), 'el historial de un registro solo para quien lo ve');
$ok(!permVeRegistro($ctx('eN1'), $full, 'doc', (object) []) && permVeRegistro($ctx('g1'), $full, 'doc', (object) []), 'el historial de la configuración, solo el gerente');
$ok(permRecupera($ctx('sN'), $full, 'leads', $por($full->leads, 'L_eN2')) && !permRecupera($ctx('sN'), $full, 'leads', $por($full->leads, 'L_eS2')), 'el subgerente recupera lo eliminado de su equipo, no de otro');
$ok(!permRecupera($ctx('eN1'), $full, 'contacts', $por($full->contacts, 'K1')) && permRecupera($ctx('g1'), $full, 'contacts', $por($full->contacts, 'K1')) && !permRecupera($ctx('ad'), $full, 'contacts', $por($full->contacts, 'K1')) && !permVeRegistro($ctx('ad'), $full, 'contacts', $por($full->contacts, 'K1')), 'una empresa o un contacto eliminado lo recupera solo el administrador');

echo "8. Mover oportunidades de etapa (Kanban)\n";
$etapa = function ($n, $id) use ($por) { $o = $por($n->opps, $id); return $o->stage . '/' . ($o->status ?? ''); };
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->opps, 'O_eN1')->stage = 'seguimiento'; });
$ok($etapa($n, 'O_eN1') === 'seguimiento/abierta' && !$av, 'el ejecutivo mueve su oportunidad a Upside');
$c = $ctx('eN1'); $v = permVista($full, $c); $ajena = $por($full->opps, 'O_eN2'); $copia = json_decode(json_encode($ajena)); $copia->stage = 'negociacion'; $v->opps[] = $copia;
$n = permAplicar($full, $v, $c);
$ok($etapa($n, 'O_eN2') === 'oferta/abierta' && $c->avisos, 'no mueve la de otro ejecutivo aunque la mande (no la ve: choca con un registro ajeno)');
[$n, $av] = $guardar('sN', function ($v) use ($por) { $por($v->opps, 'O_eN2')->stage = 'negociacion'; });
$ok($etapa($n, 'O_eN2') === 'negociacion/abierta' && !$av, 'el subgerente mueve la de un ejecutivo de su equipo');
$ok(!$por(permVista($full, $ctx('sN'))->opps, 'O_eS1'), 'y no ve (ni puede mover) las de la otra subgerencia');
[$n, $av] = $guardar('g1', function ($v) use ($por) { $por($v->opps, 'O_eS3')->stage = 'seguimiento'; });
$ok($etapa($n, 'O_eS3') === 'seguimiento/abierta' && !$av, 'la gerente mueve la de cualquier equipo');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $por($v->opps, 'O_eN1')->stage = 'inventada'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av && strpos($av[0], 'no existe') !== false, 'una etapa que no existe no se guarda');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->stage = 'adjudicada'; $o->status = 'ganada'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av && strpos($av[0], 'fecha de adjudicación') !== false, 'a Booking sin fecha de adjudicación no pasa: «' . ($av[0] ?? '') . '»');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->stage = 'adjudicada'; $o->status = 'ganada'; $o->wonAt = '2026-11-26'; $o->wonDoc = '  '; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av && strpos($av[0], 'contrato u orden de compra') !== false, 'ni sin contrato u OC');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->status = 'ganada'; $o->wonAt = '2026-11-26'; $o->wonDoc = 'OC 123'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av, 'ni ganada fuera de la columna Booking');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->stage = 'adjudicada'; $o->status = 'ganada'; $o->wonAt = '2026-11-26'; $o->wonDoc = 'OC 4500999'; });
$ok($etapa($n, 'O_eN1') === 'adjudicada/ganada' && !$av, 'con fecha y contrato u OC sí pasa a Booking');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->status = 'perdida'; $o->lossReason = 'Precio'; $o->lossComment = 'corto'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av && strpos($av[0], 'comentario') !== false, 'perdida sin un comentario que explique no se guarda');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->status = 'perdida'; $o->lossComment = 'El cliente eligió otra empresa'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av && strpos($av[0], 'motivo') !== false, 'ni sin motivo');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->status = 'perdida'; $o->lossReason = 'Precio'; $o->lossComment = 'Competidor ofertó 15% menos'; });
$ok($etapa($n, 'O_eN1') === 'oferta/perdida' && !$av, 'con motivo y comentario queda perdida');
[$n, $av] = $guardar('eN1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->status = 'postergada'; $o->nextActionDate = '2027-03-01'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av, '«Postergada» ya no existe: no se guarda');
[$n, $av] = $guardar('g1', function ($v) { $v->opps[] = (object) ['id' => 'Onueva', 'name' => 'Ganada de entrada', 'ownerId' => 'eN1', 'stage' => 'adjudicada', 'status' => 'ganada']; });
$ok(!$por($n->opps, 'Onueva') && $av, 'tampoco se crea una oportunidad ya ganada sin sus datos');
[$n, $av] = $guardar('g1', function ($v) use ($por) { $o = $por($v->opps, 'O_eN1'); $o->stage = 'adjudicada'; $o->status = 'ganada'; });
$ok($etapa($n, 'O_eN1') === 'oferta/abierta' && $av, 'la regla vale también para el gerente');

exit($fallas ? 1 : 0);
