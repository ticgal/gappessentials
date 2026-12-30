<?php
// Segunda siembra de pruebas (solo contenedores locales): entidades, categorías, ubicaciones, un grupo y un puñado de tickets
// con lo que E5-E14 tienen que leer (documentos, validación, solución, encuesta, vinculados, elementos, contrato, búsqueda guardada).
// Se ejecuta después de seed.php; escribe en stdout un JSON con los ids. No es idempotente: GLPI limpio, una vez.
require 'vendor/autoload.php';
global $kernel, $DB;
$kernel = new \Glpi\Kernel\Kernel('production');
$kernel->boot();
$auth = new \Auth();
$auth->user = new \User();
$auth->user->getFromDBbyName('glpi');
$auth->auth_succeded = true;
\Session::init($auth);
$_SESSION['glpiactive_entity'] = 0;
$_SESSION['glpiactive_entity_recursive'] = 1;
$_SESSION['glpiactiveentities'] = getSonsOf('glpi_entities', 0);

function add(string $class, array $in): int {
    $o = new $class();
    $id = $o->add($in);
    if (!$id) { fwrite(STDERR, "FALLÓ $class: " . json_encode($in) . "\n"); return 0; }
    return (int) $id;
}
function userId(string $n): int { $u = new \User(); return $u->getFromDBbyName($n) ? (int) $u->getID() : 0; }
function asUser(int $uid): void {
    $u = new \User(); $u->getFromDB($uid);
    $a = new \Auth(); $a->user = $u; $a->auth_succeded = true;
    \Session::destroy(); \Session::init($a);
}

$out = [];
$out['entA'] = add(\Entity::class, ['name' => 'Entidad A', 'entities_id' => 0]);
$out['entB'] = add(\Entity::class, ['name' => 'Entidad B', 'entities_id' => 0]);
$out['catVisible'] = add(\ITILCategory::class, ['name' => 'Impresoras', 'entities_id' => 0, 'is_recursive' => 1, 'is_helpdeskvisible' => 1, 'is_incident' => 1, 'is_request' => 1]);
$out['catOculta'] = add(\ITILCategory::class, ['name' => 'Solo técnicos', 'entities_id' => 0, 'is_recursive' => 1, 'is_helpdeskvisible' => 0, 'is_incident' => 1, 'is_request' => 1]);
$out['catPeticion'] = add(\ITILCategory::class, ['name' => 'Alta de usuario', 'entities_id' => 0, 'is_recursive' => 1, 'is_helpdeskvisible' => 1, 'is_incident' => 0, 'is_request' => 1]);
$out['locSede'] = add(\Location::class, ['name' => 'Sede central', 'entities_id' => 0, 'is_recursive' => 1]);
$out['group'] = add(\Group::class, ['name' => 'Soporte N1', 'entities_id' => 0, 'is_recursive' => 1, 'is_assign' => 1, 'is_requester' => 1, 'is_watcher' => 1]);

// Perfiles: Self-Service 1, Technician 6; un supervisor (con ASSIGN) y un self-service solo de la entidad B.
$p = new \Profile();
$sup = 0;
foreach ($DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Supervisor']]) as $r) { $sup = (int) $r['id']; }
function mkUser(string $name, int $profile, int $entity, int $recursive): int {
    $id = userId($name);
    if ($id) return $id;
    return add(\User::class, ['name' => $name, 'password' => $name, 'password2' => $name, '_profiles_id' => $profile,
        '_entities_id' => $entity, '_is_recursive' => $recursive, 'is_active' => 1]);
}
$out['sup1'] = mkUser('sup1', $sup ?: 6, 0, 1);
$out['ssb'] = mkUser('ssb', 1, $out['entB'], 1);
$ss1 = userId('ss1'); $ss2 = userId('ss2'); $tech = userId('tech1');
// El técnico de fábrica no tiene ASSIGN en tickets sin pedirlo; se le quita por si acaso y al supervisor se le deja.
$out['ss1'] = $ss1; $out['ss2'] = $ss2; $out['tech1'] = $tech;

// Encuesta interna siempre (100 %) en la entidad raíz.
$e = new \Entity(); $e->getFromDB(0);
$e->update(['id' => 0, 'inquest_config' => 1, 'inquest_rate' => 100, 'inquest_delay' => 0, 'inquest_URL' => '', 'max_closedate' => '']);
\Config::setConfigurationValues('core', ['document_max_size' => 2]);

// ---- T1: ticket de ss1, con seguimiento público con documento, privado con documento, tarea y un elemento
function png(string $name): string {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    file_put_contents(GLPI_TMP_DIR . '/' . $name, $png);
    return $name;
}
function doc(string $itemtype, int $items_id, string $name, int $uid): int {
    $n = png($name . '.png');
    return add(\Document::class, ['name' => $name, 'entities_id' => 0, '_filename' => [$n], '_prefix_filename' => [''], '_tag_filename' => [''],
        'itemtype' => $itemtype, 'items_id' => $items_id, 'users_id' => $uid]);
}

asUser($ss1);
$out['t1'] = add(\Ticket::class, ['name' => 'La impresora no imprime', 'content' => '<p>Atasco</p>', 'type' => 1, 'urgency' => 3,
    'itilcategories_id' => $out['catVisible'], 'locations_id' => $out['locSede'], '_users_id_requester' => $ss1, 'entities_id' => 0]);
$out['fu_ss_pub'] = add(\ITILFollowup::class, ['itemtype' => 'Ticket', 'items_id' => $out['t1'], 'content' => '<p>Adjunto foto</p>', 'is_private' => 0, 'users_id' => $ss1]);
doc('ITILFollowup', $out['fu_ss_pub'], 'foto-seguimiento', $ss1);
doc('Ticket', $out['t1'], 'foto-ticket', $ss1);

asUser($tech);
$out['fu_tech_priv'] = add(\ITILFollowup::class, ['itemtype' => 'Ticket', 'items_id' => $out['t1'], 'content' => '<p>Nota interna</p>', 'is_private' => 1, 'users_id' => $tech]);
doc('ITILFollowup', $out['fu_tech_priv'], 'privado', $tech);
$out['fu_tech_pub'] = add(\ITILFollowup::class, ['itemtype' => 'Ticket', 'items_id' => $out['t1'], 'content' => '<p>Mirándolo</p>', 'is_private' => 0, 'users_id' => $tech]);
$out['task_pub'] = add(\TicketTask::class, ['tickets_id' => $out['t1'], 'content' => '<p>Revisar cola</p>', 'is_private' => 0, 'users_id' => $tech, 'state' => 1]);
doc('TicketTask', $out['task_pub'], 'tarea-publica', $tech);
$out['task_priv'] = add(\TicketTask::class, ['tickets_id' => $out['t1'], 'content' => '<p>Privada</p>', 'is_private' => 1, 'users_id' => $tech, 'state' => 1]);
doc('TicketTask', $out['task_priv'], 'tarea-privada', $tech);

asUser(userId('glpi'));
$_SESSION['glpiactive_entity'] = 0; $_SESSION['glpiactive_entity_recursive'] = 1; $_SESSION['glpiactiveentities'] = getSonsOf('glpi_entities', 0);
$out['pc'] = add(\Computer::class, ['name' => 'PC-51', 'entities_id' => 0, 'is_recursive' => 1]);
add(\Item_Ticket::class, ['tickets_id' => $out['t1'], 'itemtype' => 'Computer', 'items_id' => $out['pc']]);
$out['contract'] = add(\Contract::class, ['name' => 'Soporte', 'num' => 'C-1', 'entities_id' => 0, 'is_recursive' => 1, 'begin_date' => '2026-01-01', 'duration' => 12]);
add(\Ticket_Contract::class, ['tickets_id' => $out['t1'], 'contracts_id' => $out['contract']]);
// Asignar el técnico y el grupo al T1.
add(\Ticket_User::class, ['tickets_id' => $out['t1'], 'users_id' => $tech, 'type' => 2]);

// ---- T2: ticket de ss1 con una solución pendiente de aceptar
$out['t2'] = add(\Ticket::class, ['name' => 'Sin red en la sala 2', 'content' => '<p>No hay red</p>', 'type' => 1, 'urgency' => 3,
    '_users_id_requester' => $ss1, 'entities_id' => 0]);
$out['sol2'] = add(\ITILSolution::class, ['itemtype' => 'Ticket', 'items_id' => $out['t2'], 'content' => '<p>Cable cambiado</p>', 'users_id' => $tech]);
doc('ITILSolution', $out['sol2'], 'solucion', $tech);

// ---- T3: ticket de ss1 con una validación pedida a ss1 (otro lo pidió)
$out['t3'] = add(\Ticket::class, ['name' => 'Necesito un portátil', 'content' => '<p>Portátil nuevo</p>', 'type' => 2, 'urgency' => 3,
    '_users_id_requester' => $ss2, '_users_id_observer' => $ss1, 'entities_id' => 0]);
$out['val3'] = add(\TicketValidation::class, ['tickets_id' => $out['t3'], 'itemtype_target' => 'User', 'items_id_target' => $ss1, 'comment_submission' => '<p>Apruebas?</p>', 'users_id' => $tech]);

// ---- T4: ticket de ss1 cerrado con encuesta
$out['t4'] = add(\Ticket::class, ['name' => 'Cambio de ratón', 'content' => '<p>Ratón roto</p>', 'type' => 2, 'urgency' => 2,
    '_users_id_requester' => $ss1, 'entities_id' => 0]);
$tk = new \Ticket(); $tk->update(['id' => $out['t4'], 'status' => \CommonITILObject::CLOSED]);
$out['t4_survey'] = (int) ($DB->request(['FROM' => 'glpi_ticketsatisfactions', 'WHERE' => ['tickets_id' => $out['t4']]])->current()['id'] ?? 0);

// ---- vinculados: T1 ↔ T2 y T1 ↔ ticket de la entidad B
$out['tB'] = add(\Ticket::class, ['name' => 'Ticket de la entidad B', 'content' => '<p>B</p>', 'type' => 1, 'entities_id' => $out['entB'], '_users_id_requester' => $out['ssb']]);
add(\Ticket_Ticket::class, ['tickets_id_1' => $out['t1'], 'tickets_id_2' => $out['t2'], 'link' => 1]);
add(\Ticket_Ticket::class, ['tickets_id_1' => $out['t1'], 'tickets_id_2' => $out['tB'], 'link' => 1]);

// ---- un cambio del técnico
$out['change'] = add(\Change::class, ['name' => 'Cambio de firewall', 'content' => '<p>x</p>', 'entities_id' => 0, '_users_id_requester' => $tech]);

// ---- búsqueda guardada de ss1 (tickets abiertos suyos) y una pública de glpi
asUser($ss1);
$crit = ['criteria' => [['field' => 12, 'searchtype' => 'equals', 'value' => 'notold']], 'sort' => 19, 'order' => 'DESC'];
$out['ss_ss1'] = add(\SavedSearch::class, ['name' => 'Mis abiertos', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Ticket', 'users_id' => $ss1,
    'is_private' => 1, 'entities_id' => 0, 'url' => '/front/ticket.php?' . http_build_query($crit)]);
asUser($tech);
$out['ss_tech_priv'] = add(\SavedSearch::class, ['name' => 'Privada del técnico', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Ticket', 'users_id' => $tech,
    'is_private' => 1, 'entities_id' => 0, 'url' => '/front/ticket.php?' . http_build_query($crit)]);
asUser(userId('glpi'));
$out['ss_tech_pub'] = add(\SavedSearch::class, ['name' => 'Pública del técnico', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Ticket', 'users_id' => $tech,
    'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1, 'url' => '/front/ticket.php?' . http_build_query($crit)]);
// ---- un problema del técnico, con solicitante ss1 (que no tiene derecho de problemas: no debe verlo), un documento, un seguimiento,
// una tarea, un elemento, análisis, y vinculado a T1 y al cambio; y búsquedas guardadas de problemas y de cambios.
asUser($tech);
$out['problem'] = add(\Problem::class, ['name' => 'Caídas recurrentes de la impresora', 'content' => '<p>Se repite</p>', 'entities_id' => 0,
    '_users_id_requester' => $ss1, '_users_id_assign' => $tech, 'impactcontent' => '<p>Impacto</p>', 'causecontent' => '<p>Causa</p>', 'symptomcontent' => '<p>Síntomas</p>']);
$out['fu_problem'] = add(\ITILFollowup::class, ['itemtype' => 'Problem', 'items_id' => $out['problem'], 'content' => '<p>Investigando</p>', 'is_private' => 0, 'users_id' => $tech]);
doc('Problem', $out['problem'], 'foto-problema', $tech);
doc('ITILFollowup', $out['fu_problem'], 'foto-seguimiento-problema', $tech);
$out['task_problem'] = add(\ProblemTask::class, ['problems_id' => $out['problem'], 'content' => '<p>Revisar logs</p>', 'is_private' => 0, 'users_id' => $tech, 'state' => 1]);
$out['problem_b'] = add(\Problem::class, ['name' => 'Problema de la entidad B', 'content' => '<p>B</p>', 'entities_id' => $out['entB'], '_users_id_requester' => $out['ssb']]);
asUser(userId('glpi'));
$_SESSION['glpiactive_entity'] = 0; $_SESSION['glpiactive_entity_recursive'] = 1; $_SESSION['glpiactiveentities'] = getSonsOf('glpi_entities', 0);
add(\Item_Problem::class, ['problems_id' => $out['problem'], 'itemtype' => 'Computer', 'items_id' => $out['pc']]);
add(\Problem_Ticket::class, ['problems_id' => $out['problem'], 'tickets_id' => $out['t1']]);
add(\Change_Problem::class, ['problems_id' => $out['problem'], 'changes_id' => $out['change']]);
asUser($tech);
$out['ss_problem_priv'] = add(\SavedSearch::class, ['name' => 'Problemas abiertos', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Problem', 'users_id' => $tech,
    'is_private' => 1, 'entities_id' => 0, 'url' => '/front/problem.php?' . http_build_query($crit)]);
$out['ss_change_priv'] = add(\SavedSearch::class, ['name' => 'Cambios abiertos', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Change', 'users_id' => $tech,
    'is_private' => 1, 'entities_id' => 0, 'url' => '/front/change.php?' . http_build_query($crit)]);
asUser(userId('glpi'));
$out['ss_problem_pub'] = add(\SavedSearch::class, ['name' => 'Problemas públicos', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Problem', 'users_id' => $tech,
    'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1, 'url' => '/front/problem.php?' . http_build_query($crit)]);
// tech1 con zona con horario de verano (E2 `timezone`, C-45); ss1 se queda con la del servidor.
$u = new \User(); $u->getFromDBbyName('tech1'); $u->update(['id' => $u->getID(), 'timezone' => 'Europe/Madrid']);

// ---- seguridad de las búsquedas guardadas de cambios y problemas: un perfil de entidad limitada (Admin solo de la B, sin recursividad)
// y un Hotliner (READALL sin READMY); búsquedas públicas de la raíz (recursivas) con y sin criterio OR.
$out['adminb'] = mkUser('adminb', 3, $out['entB'], 0);
$out['hot1'] = mkUser('hot1', 5, 0, 1);
asUser(userId('glpi'));
$_SESSION['glpiactive_entity'] = 0; $_SESSION['glpiactive_entity_recursive'] = 1; $_SESSION['glpiactiveentities'] = getSonsOf('glpi_entities', 0);
$out['change_b'] = add(\Change::class, ['name' => 'Cambio de la entidad B', 'content' => '<p>B</p>', 'entities_id' => $out['entB'], '_users_id_requester' => $out['ssb']]);
$out['ss_change_pub'] = add(\SavedSearch::class, ['name' => 'Cambios públicos', 'type' => \SavedSearch::SEARCH, 'itemtype' => 'Change', 'users_id' => $tech,
    'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1, 'url' => '/front/change.php?' . http_build_query($crit)]);
// Todos los problemas con OR: «estado = nuevo» O «nombre contiene "e"»; y «estado = nuevo» O «entidad = raíz» (el OR no puede sacar lo de fuera).
$crit_or1 = ['criteria' => [['field' => 12, 'searchtype' => 'equals', 'value' => 1], ['link' => 'OR', 'field' => 1, 'searchtype' => 'contains', 'value' => 'e']]];
$crit_or2 = ['criteria' => [['field' => 12, 'searchtype' => 'equals', 'value' => 1], ['link' => 'OR', 'field' => 80, 'searchtype' => 'equals', 'value' => 0]]];
foreach (['Problem' => 'problem', 'Change' => 'change'] as $it => $front) {
    $out['ss_or1_' . $front] = add(\SavedSearch::class, ['name' => "$it OR nombre", 'type' => \SavedSearch::SEARCH, 'itemtype' => $it, 'users_id' => $tech,
        'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1, 'url' => "/front/$front.php?" . http_build_query($crit_or1)]);
    $out['ss_or2_' . $front] = add(\SavedSearch::class, ['name' => "$it OR entidad", 'type' => \SavedSearch::SEARCH, 'itemtype' => $it, 'users_id' => $tech,
        'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1, 'url' => "/front/$front.php?" . http_build_query($crit_or2)]);
}
echo json_encode($out), "\n";
