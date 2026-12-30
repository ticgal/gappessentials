<?php
// Adjunta un documento real a un ticket (la v2 no sube ficheros): uso: php seed_doc.php <ticket_id>
require 'vendor/autoload.php';
global $kernel, $DB;
$kernel = new \Glpi\Kernel\Kernel('production'); $kernel->boot();
$auth = new \Auth(); $auth->user = new \User(); $auth->user->getFromDBbyName('glpi'); $auth->auth_succeded = true; \Session::init($auth);
$tid = (int) $argv[1];
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$name = 'foto' . $tid . '.png';
file_put_contents(GLPI_TMP_DIR . '/' . $name, $png);
$d = new \Document();
$id = $d->add(['name' => 'foto ' . $tid, 'entities_id' => 0, '_filename' => [$name], '_prefix_filename' => [''], '_tag_filename' => [''],
    'itemtype' => 'Ticket', 'items_id' => $tid]);
echo json_encode(['document' => $id]), "\n";
