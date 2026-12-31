<?php
// Joan actualiza una actividad existente (actualizar_actividad), con los permisos de la cuenta del agente.
// Uso: php agente-actividad.test.php ../app
$app = realpath($argv[1]);
$src = file_get_contents("$app/api.php");
$fin = strpos($src, "/* ---------- Clave ---------- */");
$codigo = substr($src, strpos($src, '<?php') + 5, $fin - 5);
$codigo = preg_replace('/^header\(.*$/m', '', $codigo);
$codigo = str_replace("require __DIR__ . '/almacen.php';", 'require ' . var_export("$app/almacen.php", true) . ';', $codigo);
$codigo = str_replace(["\$configFile = __DIR__ . '/config.php';", "if (!is_file(\$configFile))", "require \$configFile;"], ['', 'if (false)', ''], $codigo);
eval($codigo);
require "$app/permisos.php";
require __DIR__ . '/equipo-prueba.php';
$fallas = 0;
$ok = function ($c, $m) use (&$fallas) { echo ($c ? '  ✓ ' : '  ✗ ') . $m . "\n"; if (!$c) $fallas++; };
$DIR = directorioPrueba();
$ctx = function ($id) use ($DIR) { foreach ($DIR as $u) if ($u->id === $id) return permCtx($u, $DIR); };
$por = function ($l, $id) { foreach ($l as $x) if ($x->id === $id) return $x; return null; };
// Igual que la acción agente-escribir de api.php: vista de la cuenta, cambios, permisos (lo no permitido rechaza todo)
$joan = function ($quien, $ops, $full) use ($ctx) {
    $c = $ctx($quien); $v = permVista($full, $c);
    try { $hecho = aplicarAgente($v, json_decode(json_encode($ops))); } catch (Exception $e) { return [null, $e->getMessage()]; }
    $n = permAplicar($full, $v, $c);
    return $c->avisos ? [null, implode(' ', $c->avisos)] : [$n, $hecho];
};
$full = datosPrueba();
$full->activities[] = (object) ['id' => 'A_resp', 'userId' => 'eN1', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'companyId' => 'C1', 'type' => 'Email', 'desc' => 'Envié la propuesta',
    'result' => '', 'nextAction' => 'Llamar por la propuesta', 'nextActionDate' => '2026-11-27', 'date' => '2026-11-25', 'taskId' => 'T_resp'];
$full->tasks[] = (object) ['id' => 'T_resp', 'title' => 'Llamar por la propuesta', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'assigneeId' => 'eN1', 'status' => 'Pendiente', 'due' => '2026-11-27'];

echo "Joan: actualizar_actividad\n";
$er = error_reporting(E_ALL & ~E_WARNING); // los datos de prueba son mínimos (sin montos ni fechas)
$r = resumenAgente((object) ['data' => permVista($full, $ctx('eN1'))], null);
error_reporting($er);
$notas = []; foreach ($r['oportunidades_abiertas'] as $o) foreach ($o['ultimas_notas'] ?? [] as $x) $notas[] = $x;
$ok((bool) array_filter($notas, function ($x) { return $x['id'] === 'A_resp' && $x['proxima_accion'] === 'Llamar por la propuesta'; }), 'el resumen trae el id y la próxima acción de las últimas notas');

// Bloque «excel_2027»: Booking con su saldo y cerradas sin venta, solo de lo que ve cada cuenta
$g = permCopia($full);
$X = function ($id, $de, $st, $x, $m = []) use ($g) { $g->opps[] = (object) array_merge(['id' => $id, 'code' => $id, 'name' => $id, 'companyId' => 'C1', 'ownerId' => $de, 'status' => $st, 'stage' => $st === 'abierta' ? 'oferta' : 'adjudicada', 'prob' => 10, 'stageEnteredAt' => '2026-12-01', 'createdAt' => '2026-12-01', 'x' => (object) ($x + ['nombre' => $id, 'mesImpl' => '2027-01-01'])], $m); };
$X('BK1', 'eN1', 'ganada', ['etapa' => 'Booking', 'adjMensual' => 1000000, 'adjOneShot' => 3000000], ['wonAt' => '2026-12-10']);
$X('BK2', 'eS1', 'ganada', ['etapa' => 'Booking', 'seOneShot' => 5000000], ['wonAt' => '2026-12-11']);
$X('PE1', 'eN1', 'perdida', ['etapa' => 'Desierto'], ['cierre' => 'Desierto', 'lossReason' => 'Precio', 'lostAt' => '2026-12-12']);
$X('AB1', 'eN1', 'abierta', ['etapa' => 'Pipeline', 'code' => 'CM-001', 'sf' => 1000000]);
foreach ([['F1', 'Emitida', 4000000], ['F2', 'Por emitir', 2000000], ['F3', 'Anulada', 1000000]] as $q) $g->invoices[] = (object) ['id' => $q[0], 'oppId' => 'BK1', 'status' => $q[1], 'net' => $q[2], 'date' => '2027-01-05'];
$er = error_reporting(E_ALL & ~E_WARNING);
$ex = function ($q) use ($g, $ctx) { return resumenAgente((object) ['data' => permVista($g, $ctx($q))], null); };
$rN = $ex('eN1'); $rG = $ex('g1');
error_reporting($er);
$bk = array_column($rN['excel_2027']['booking'], null, 'codigo');
$ok(isset($bk['BK1']) && $bk['BK1']['valor_contrato'] == 15000000 && $bk['BK1']['facturado'] == 4000000 && $bk['BK1']['por_facturar'] == 11000000, 'el resumen trae los Booking con valor del contrato, facturado (solo emitidas y pagadas) y por facturar');
$ok(!isset($bk['BK2']) && in_array('BK2', array_column($rG['excel_2027']['booking'], 'codigo'), true), 'el Booking de otra subgerencia no le llega al ejecutivo; al gerente sí');
$ok(in_array(['PE1', 'Desierto', 'Precio'], array_map(function ($x) { return [$x['codigo'], $x['cierre'], $x['motivo']]; }, $rN['excel_2027']['cerradas_sin_venta']), true), 'y las cerradas sin venta con su motivo');
$ab = array_column($rN['oportunidades_abiertas'], null, 'codigo')['AB1']['excel_2027'];
$ok($ab['id'] === 'CM-001' && $ab['valor_anual_contrato'] == 12000000 && $ab['aporte_2027'] == 12000000 && $ab['potencial_ponderado'] == 1200000, 'cada abierta usa los nombres de campos acordados para Joan');

[$n, $h] = $joan('eN1', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_resp', 'resultado' => 'Esperando respuesta', 'fecha_proxima_accion' => '2026-12-03']], $full);
$a = $n ? $por($n->activities, 'A_resp') : null; $t = $n ? $por($n->tasks, 'T_resp') : null;
$ok($a && $a->result === 'Esperando respuesta' && $a->nextActionDate === '2026-12-03', 'el autor actualiza resultado y fecha de la próxima acción' . ($n ? '' : ": $h"));
$ok($t && $t->due === '2026-12-03' && $t->assigneeId === 'eN1' && count(array_filter($n->tasks, function ($x) { return $x->title === 'Llamar por la propuesta'; })) === 1, 'la tarea se corre sin duplicarse y conserva su responsable');
$ok($a && count($a->hist) === 1 && $a->hist[0]->by === 'eN1' && $a->hist[0]->via === 'Joan' && $a->hist[0]->nextActionDate === '2026-11-27', 'el historial guarda lo anterior, quién y que fue por Joan');
$ok($n && (bool) array_filter($n->audit, function ($x) { return $x->field === 'Resultado (Joan)' && $x->userId === 'eN1'; }), 'el cambio queda en la auditoría a nombre de la cuenta');

[$n, $h] = $joan('eN2', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_resp', 'resultado' => 'pisada']], $full);
$ok(!$n && strpos($h, 'no encontré la actividad') !== false, 'el Joan de otro ejecutivo no la encuentra (no la ve)');

[$n, $h] = $joan('sN', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_resp', 'resultado' => 'Respondió']], $full);
$ok($n && $por($n->activities, 'A_resp')->result === 'Respondió', 'el Joan de la subgerente la actualiza (ejecutivo de su equipo)');

$b = permCopia($full); $b->tasks[] = (object) ['id' => 'T_sN', 'title' => 'Revisar con gerencia', 'entityType' => 'opp', 'entityId' => 'O_eN1', 'assigneeId' => 'sN', 'status' => 'Pendiente', 'due' => '2026-12-01'];
foreach ($b->activities as $x) if ($x->id === 'A_sN_en_eN1') { $x->nextAction = 'Revisar con gerencia'; $x->nextActionDate = '2026-12-01'; $x->taskId = 'T_sN'; }
[$n, $h] = $joan('eN1', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_sN_en_eN1', 'resultado' => 'Visto con el cliente']], $b);
$ok($n && $por($n->activities, 'A_sN_en_eN1')->result === 'Visto con el cliente', 'el dueño de la oportunidad actualiza el resultado de la gestión de su subgerente');
[$n, $h] = $joan('eN1', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_sN_en_eN1', 'fecha_proxima_accion' => '2026-12-15']], $b);
$ok(!$n && strpos($h, 'No tienes permiso') !== false, 'pero no corre la tarea de su subgerente: se rechaza todo y no se guarda nada');

[$n, $h] = $joan('eN1', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_resp', 'proxima_accion' => 'Visita']], $full);
$ok(!$n && strpos($h, 'fecha_proxima_accion') !== false, 'la próxima acción sin fecha se rechaza');
[$n, $h] = $joan('eN1', [['tipo' => 'actualizar_actividad', 'actividad' => 'A_resp', 'resultado' => '']], $full);
$ok($n && count($h) === 1 && strpos($h[0], "Sin cambios") === 0 && empty($por($n->activities, 'A_resp')->hist), 'sin cambios no deja historial');
exit($fallas ? 1 : 0);
