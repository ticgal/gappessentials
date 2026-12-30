<?php

use GlpiPlugin\Gappessentials\Config;
use GlpiPlugin\Gappessentials\OAuthClientManager;

/** @var array $CFG_GLPI */
global $CFG_GLPI;

$plugin = new Plugin();
if (!$plugin->isInstalled('gappessentials') || !$plugin->isActivated('gappessentials')) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

Session::checkRight('config', UPDATE);

$config = new Config();
if (isset($_POST['update'])) {
    $config->check($_POST['id'], UPDATE);
    $config->update(['id' => (int) $_POST['id'], 'requesttypes_id' => (int) ($_POST['requesttypes_id'] ?? 0)]);
    Html::back();
}
if (isset($_POST['recreate_client'])) {
    $config->check((int) $_POST['id'], UPDATE);
    OAuthClientManager::purge();
    $config->update(['id' => 1, 'oauthclients_id' => 0]);
    OAuthClientManager::ensure();
    Html::back();
}

Html::redirect($CFG_GLPI['root_doc'] . '/front/config.form.php?forcetab=' . urlencode(Config::class . '$1'));
