<?php
// Activa el segundo factor de `ss2` con un secreto conocido y códigos de respaldo ya generados (solo contenedores locales).
require 'vendor/autoload.php';
global $kernel;
$kernel = new \Glpi\Kernel\Kernel('production');
$kernel->boot();
$u = new \User();
$u->getFromDBbyName('ss2');
$m = new \Glpi\Security\TOTPManager();
$m->setSecretForUser($u->getID(), 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
$m->regenerateBackupCodes($u->getID());
echo json_encode(['2fa' => $m->is2FAEnabled($u->getID()), 'respaldo' => $m->isBackupCodesAvailable($u->getID())]), "\n";
