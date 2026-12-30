<?php
// Siembra de pruebas para GLPI 12 (solo contenedores locales): usuarios, cliente OAuth y la API de alto nivel.
require 'vendor/autoload.php';
global $kernel, $DB;
$kernel = new \Glpi\Kernel\Kernel('production');
$kernel->boot();
$auth = new \Auth();
$auth->user = new \User();
$auth->user->getFromDBbyName('glpi');
$auth->auth_succeded = true;
\Session::init($auth);

\Config::setConfigurationValues('core', ['enable_hlapi' => 1]);

function mk(string $name, int $profile): int {
    $u = new \User();
    if ($u->getFromDBbyName($name)) return $u->getID();
    return $u->add(['name' => $name, 'password' => $name, 'password2' => $name, '_profiles_id' => $profile,
        '_entities_id' => 0, '_is_recursive' => 1, 'is_active' => 1]);
}
$out = ['ss1' => mk('ss1', 1), 'ss2' => mk('ss2', 1), 'tech1' => mk('tech1', 6)];

$c = new \OAuthClient();
$row = $DB->request(['FROM' => 'glpi_oauthclients', 'WHERE' => ['name' => 'prueba']])->current();
if (!$row) {
    $id = $c->add(['name' => 'prueba', 'is_active' => 1, 'is_confidential' => 1, 'grants' => ['password'], 'scopes' => ['api', 'graphql']]);
    $row = $DB->request(['FROM' => 'glpi_oauthclients', 'WHERE' => ['id' => $id]])->current();
}
$out['oauth'] = ['id' => $row['identifier'], 'secret' => (new \GLPIKey())->decrypt($row['secret'])];
echo json_encode($out), "\n";
