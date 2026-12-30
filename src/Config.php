<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Migration;
use Plugin;
use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use Session;

/**
 * La configuración del plugin: una sola fila. Se ve en Configuración → General → Gapp Essentials.
 *
 * No declara `$rightname`: GLPI 12 exige que lleve tipo y GLPI 11 que no lo lleve, así que ninguna forma carga en los dos. En su
 * lugar, cada `can*()` pide el derecho `config`; el `(bool)` es porque en GLPI 11 `haveRight()` devuelve un entero.
 */
class Config extends CommonDBTM
{
    /** Prefijo del código de conexión que la app entiende (`gappconnect1:` + base64url del JSON). */
    public const CONNECTION_CODE_PREFIX = 'gappconnect1:';

    public static function canCreate(): bool
    {
        return (bool) Session::haveRight('config', UPDATE);
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight('config', READ);
    }

    public static function canUpdate(): bool
    {
        return (bool) Session::haveRight('config', UPDATE);
    }

    public static function canDelete(): bool
    {
        return (bool) Session::haveRight('config', DELETE);
    }

    public static function canPurge(): bool
    {
        return (bool) Session::haveRight('config', PURGE);
    }

    public static function getTypeName($nb = 0)
    {
        return __('Gapp Essentials', 'gappessentials');
    }

    public static function getIcon()
    {
        return PLUGIN_GAPPESSENTIALS_ICON;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item->getType() === 'Config' ? self::createTabEntry(self::getTypeName()) : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item->getType() === 'Config') {
            self::showConfigForm();
        }

        return true;
    }

    public static function showConfigForm(): void
    {
        $config = new self();
        $config->getFromDB(1);
        $code = self::connectionCode();

        TemplateRenderer::getInstance()->display('@gappessentials/config.html.twig', [
            'item'            => $config,
            'can_update'      => self::canUpdate(),
            'connection_code' => $code,
            'qr_svg'          => $code !== null ? self::qr($code) : null,
            'drift'           => OAuthClientManager::drift(),
            'client_missing'  => OAuthClientManager::row() === null,
        ]);
    }

    public static function oauthClientId(): int
    {
        $config = new self();

        return $config->getFromDB(1) ? (int) $config->fields['oauthclients_id'] : 0;
    }

    public static function appRequestType(): int
    {
        $config = new self();

        return $config->getFromDB(1) ? (int) $config->fields['requesttypes_id'] : 0;
    }

    /**
     * El código de conexión: la dirección de este GLPI y el cliente de la app, en un texto que se pega o se lee con la cámara.
     * Con él la app no pregunta a E1. Lleva el secreto del cliente, que es el mismo que E1 entrega a cualquiera (ADR-0165, ajuste):
     * no se le da más peso del que tiene.
     */
    public static function connectionCode(): ?string
    {
        global $CFG_GLPI;

        $credentials = OAuthClientManager::credentials();
        if ($credentials === null) {
            return null;
        }
        $json = json_encode(['url' => rtrim((string) $CFG_GLPI['url_base'], '/')] + $credentials, JSON_UNESCAPED_SLASHES);

        return self::CONNECTION_CODE_PREFIX . rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
    }

    private static function qr(string $text): string
    {
        return (new BaconQrCodeProvider(4, '#ffffff', '#000000', 'svg'))->getQRCodeImage($text, 260);
    }

    public static function install(Migration $migration): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $table = self::getTable();
        if (!$DB->tableExists($table)) {
            $migration->displayMessage("Installing $table");
            $DB->runFile(Plugin::getPhpDir('gappessentials') . '/install/mysql/empty.sql');
            (new self())->add(['id' => 1, 'requesttypes_id' => 0]);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->displayMessage('Uninstalling ' . self::getTable());
        $migration->dropTable(self::getTable());
    }
}
