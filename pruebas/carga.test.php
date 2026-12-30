<?php
// Reglas de la planilla 2027 y de la carga inicial en el servidor (permisos.php y guardado.php).
// Usa lo que dejó carga.test.js. Uso: php carga.test.php ../app /tmp/crm-carga.json
$APP = realpath($argv[1]);
require "$APP/permisos.php"; require "$APP/guardado.php"; require __DIR__ . '/equipo-prueba.php';
$fallas = 0;
$ok = function ($c, $m) use (&$fallas) { echo ($c ? '  ✓ ' : '  ✗ ') . $m . "\n"; if (!$c) $fallas++; };
$DIR = directorioPrueba();
$ctx = function ($id) use ($DIR) { foreach ($DIR as $u) if ($u->id === $id) return permCtx($u, $DIR); };
$por = function ($l, $id) { foreach ($l as $x) if ($x->id === $id) return $x; return null; };
$j = json_decode(file_get_contents($argv[2]));
// Guarda como lo hace api.php: cambios de la pantalla sobre los datos completos, permisos y códigos
$guardar = function ($quien, $full, $f) use ($ctx) { $c = $ctx($quien); $v = permVista($full, $c); $f($v); $n = permAplicar($full, $v, $c); list($av) = guardCodigos($full, $n, $c); return [$n, array_merge($c->avisos, $av)]; };

echo "1. Carga inicial\n";
$full = $j->antes; $carga = function ($v) use ($j) { foreach (['companies', 'opps', 'activities', 'config', 'cargaInicial', 'audit'] as $k) $v->$k = permCopia($j->despues->$k); };
[$n, $av] = $guardar('g1', $full, $carga);
$ok(count($n->opps) === 4 && count($n->activities) === 2 && !$av && isset($n->cargaInicial->eN1), 'el gerente la hace y entran las 4 oportunidades y 2 reuniones' . ($av ? ': ' . $av[0] : ''));
$ok($n->cargaInicial->eN1->by === 'g1' && count(array_filter($n->opps, function ($o) { return $o->ownerId === 'eN1' && preg_match('/^OP-\d{6}-\d{2}$/', $o->code) && $o->x->code !== ''; })) === 4, 'queda quién la hizo; cada una con código OP e ID del Excel');
$nuevas = array_values(array_filter($n->companies, function ($c) { return isset($c->carga); }));
$ok($nuevas && !array_filter($nuevas, function ($c) { return $c->createdBy !== 'eN1'; }) && $por($n->companies, 'cM')->createdBy === 'eN2', 'las empresas nuevas quedan como creadas por esa persona, para que pueda editarlas');
foreach (['eN1', 'sN'] as $q) { [$m, $av] = $guardar($q, $full, $carga); $ok(count(permLista($m, 'opps')) === 0 && !isset($m->cargaInicial) && $av, "$q no puede hacerla, aunque la mande directo al servidor"); }
[$m, $av] = $guardar('g1', $n, function ($v) { $o = permCopia($v->opps[0]); $o->id = 'otra'; $v->opps[] = $o; });
$ok(count($m->opps) === 4 && $av && strpos($av[0], 'ya se le hizo') !== false, 'una segunda carga a la misma persona no entra: «' . ($av[0] ?? '') . '»');
[$m] = $guardar('g1', $n, function ($v) { unset($v->cargaInicial); });
[$m2] = $guardar('g1', $n, function ($v) { $v->cargaInicial->eN1->at = '2020-01-01'; });
$ok(isset($m->cargaInicial->eN1) && $m2->cargaInicial->eN1->at === $n->cargaInicial->eN1->at, 'el registro de la carga no se borra ni se cambia');
$ve = permVista($n, $ctx('eN1')); $v2 = permVista($n, $ctx('eN2'));
$ok(count($ve->opps) === 4 && !isset($ve->cargaInicial) && count($v2->opps) === 0 && count($v2->activities) === 0, 'Paula ve lo suyo; otro ejecutivo no recibe nada de esa carga');
$ok(count(permVista($n, $ctx('sN'))->opps) === 4 && count(permVista($n, $ctx('sS'))->opps) === 0 && count(permVista($n, $ctx('g1'))->opps) === 4, 'su subgerente y el gerente la ven; la otra subgerencia no');

$err = ''; try { permAplicar($full, permCopia($j->despues), $ctx('ad')); } catch (PermRechazo $e) { $err = $e->getMessage(); }
$ok($err !== '', 'el administrador tampoco: no guarda datos comerciales');

echo "2. Campos de la planilla\n";
$id = $n->opps[0]->id;   // CM-001, en Pipeline
$camb = function ($quien, $f, $base = null) use ($guardar, $n, $por, $id) { $r = $guardar($quien, $base ?: $n, function ($v) use ($f, $por, $id) { $f($por($v->opps, $id), $v); }); return [$por($r[0]->opps, $id), $r[1], $r[0]]; };
[$o, $av] = $camb('eN1', function ($o) { $o->x->sf = 13000000; $o->x->code = 'CM-999'; $o->carga = '2020-01-01'; $o->prob = 99; $o->x->etapa = 'Booking'; });
$ok($o->x->sf === 13000000 && $o->x->code === 'CM-001' && $o->carga !== '2020-01-01' && $o->prob === 10 && $o->x->etapa === 'Pipeline', 'Paula cambia un monto; el ID del Excel, la etapa de la planilla y la probabilidad los fija el servidor');
foreach ([['sf', -1, 'negativo'], ['sf', '12 MM', 'texto en un monto'], ['mgeCot', 25, 'porcentaje sobre 100 %'], ['mesImpl', '2027-13-01', 'fecha que no existe'], ['nombre', ' ', 'sin nombre'], ['otroCampo', 'x', 'campo que no es de la planilla']] as [$k, $v, $q]) {
    [$o, $av] = $camb('eN1', function ($o) use ($k, $v) { $o->x->$k = $v; }); $ok(json_encode($o) === json_encode($n->opps[0]) && $av, "no se guarda: $q");
}
[$o, $av] = $camb('eN1', function ($o) { unset($o->x); }); $ok(isset($o->x) && $av, 'no se pueden quitar los campos');
[$o, $av] = $camb('eN2', function ($o) use (&$visto) { $visto = $o; if ($o) $o->x->sf = 1; }); $ok($visto === null && $o->x->sf === 12000000.5, 'otro ejecutivo no la recibe ni la cambia');

echo "3. Cambios de etapa\n";
[$o, $av] = $camb('eN1', function ($o) { $o->stage = 'seguimiento'; });
$ok($o->stage === 'oferta' && $av && strpos($av[0], 'propuesta') !== false, 'a Upside sin la fecha de la propuesta no pasa');
[$o, $av, $u] = $camb('eN1', function ($o) { $o->stage = 'seguimiento'; $o->x->fechaPropuesta = '2026-12-01'; $o->x->obs = 'Oferta (SSFF): OF-10'; });
$ok($o->stage === 'seguimiento' && $o->prob === 30 && $o->x->etapa === 'Upside' && !$av, 'con la fecha sí, y queda en 30 %');
[$o, $av] = $camb('eN1', function ($o) { $o->x->obs = 'presale (ssee):  pre-1 | nota'; });
$ok($av && strpos($av[0], 'ya lo usa otra') !== false && strpos($av[0], 'CM-') === false && $o->x->obs === '', 'un código de proyecto repetido no entra, y no dice en cuál está');
[$m, $av] = $guardar('eN2', $u, function ($v) { $v->opps[] = (object) ['id' => 'oT', 'name' => 'X', 'companyId' => 'cM', 'ownerId' => 'eN2', 'status' => 'abierta', 'stage' => 'oferta', 'x' => (object) ['nombre' => 'X', 'obs' => 'Oferta (SSFF): OF-10']]; });
$ok(count($m->opps) === 4 && $av, 'tampoco si la otra es de alguien que esa persona no ve');
$gana = function ($o) { $o->status = 'ganada'; $o->stage = 'adjudicada'; $o->wonAt = '2026-12-20'; $o->wonDoc = 'OC 1'; };
[$o, $av] = $camb('g1', $gana); $ok($o->status === 'abierta' && $av && strpos($av[0], 'monto adjudicado') !== false, 'a Booking sin monto adjudicado no pasa, ni para el gerente');
[$o, $av, $b] = $camb('eN1', function ($o) use ($gana) { $gana($o); $o->x->adjMensual = 12000000; });
$ok($o->status === 'ganada' && $o->prob === 100 && $o->x->etapa === 'Booking', 'con todos los datos sí');
[$o] = $camb('eN1', function ($o) { $o->stage = 'adjudicada'; }); $ok($o->stage === 'oferta', 'no se puede dejar en la columna Booking sin cerrarla');
$sale = function ($o) { $o->status = 'abierta'; $o->stage = 'negociacion'; };
[$o] = $camb('eN1', $sale, $b); $ok($o->status === 'abierta' && $o->x->etapa === 'Forecast', 'un Booking sin facturas puede volver atrás');
$b2 = permCopia($b); $b2->invoices = [(object) ['id' => 'f1', 'oppId' => $id, 'status' => 'Pagada', 'net' => 1]];
[$o, $av] = $camb('g1', $sale, $b2); $ok($o->status === 'ganada' && $av && strpos($av[0], 'facturas') !== false, 'con una factura pagada no, ni para el gerente');
[$o] = $camb('eN1', function ($o, $v) use ($sale) { $v->invoices[0]->status = 'Anulada'; $sale($o); }, $b2); $ok($o->status === 'abierta', 'si se anula la factura, sí');
$cierra = function ($c) { return function ($o) use ($c) { $o->status = 'perdida'; $o->lossReason = 'Precio'; $o->lossComment = 'Otro proveedor cobró menos'; if ($c) $o->cierre = $c; }; };
[$o, $av] = $camb('eN1', $cierra('')); $ok($o->status === 'abierta' && $av, 'para cerrarla hay que decir si fue No adjudicado o Desierto');
[$o] = $camb('eN1', $cierra('Desierto')); $ok($o->status === 'perdida' && $o->prob === 0 && $o->x->etapa === 'Desierto' && $o->x->motivoPerdida === 'Precio', 'y el motivo queda también en la planilla');

echo "4. Dos personas en la misma oportunidad\n";
$a = $n->opps[0]; $x1 = permCopia($a); $x1->x->sf = 1; $x2 = permCopia($a); $x2->x->obs = 'nota';
$m = guardMezclarRegistro($a, $x1, $x2, []); $ok($m && $m->x->sf === 1 && $m->x->obs === 'nota', 'si cambiaron campos distintos de la planilla, se juntan');
$x2->x->sf = 2; $ok(guardMezclarRegistro($a, $x1, $x2, []) === null, 'si cambiaron el mismo, es conflicto');
echo $fallas ? "\n$fallas pruebas fallaron\n" : "\nTodas las pruebas de la carga y la planilla pasaron\n";
exit($fallas ? 1 : 0);
