<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Dropdown;
use GLPIKey;
use OAuthClient;

/**
 * El cliente OAuth de la app: uno solo, creado al instalar y respetado después (ADR-0165).
 *
 * Es un cliente **confidencial** (`Glpi\OAuth\Client::isConfidential()` es `true` fijo `[HECHO]` en 12.0.3): el canje del código y el
 * refresco exigen `client_secret` también con PKCE. Ese secreto va en una app pública, así que no protege nada por sí mismo; lo que
 * limita el daño es el cliente: **solo** `authorization_code` (el `refresh_token` lo admite el núcleo siempre), solo el scope `api` y
 * un `redirect_uri` exacto. Sin `password` ni `client_credentials`, quien extrae el secreto de la app no puede probar contraseñas en
 * `/token` ni saltarse el segundo factor: tiene que pasar por el login web de GLPI.
 */
final class OAuthClientManager
{
    public const NAME = 'Gapp Selfservice';
    public const REDIRECT_URI = 'gal.tic.gapp.selfservice://oauth';
    public const GRANTS = ['authorization_code'];
    public const SCOPES = ['api'];

    /** La página de entrada por el navegador, relativa a la raíz de GLPI (E1 `web_entry`, contrato §18). */
    public const WEB_ENTRY = '/plugins/gappessentials/front/authorize.php';

    /** El login de GLPI en el idioma de la app, **sin sesión** (E1 `web_login`, contrato §21). */
    public const WEB_LOGIN = '/plugins/gappessentials/front/login.php';

    /** Crea el cliente si no existe y deja su id en la configuración. */
    public static function ensure(): void
    {
        if (self::row() !== null) {
            return;
        }
        $client = new OAuthClient();
        $id = $client->add([
            'name'            => self::NAME,
            'is_active'       => 1,
            'is_confidential' => 1,
            'grants'          => self::GRANTS,
            'scopes'          => self::SCOPES,
            'redirect_uri'    => [self::REDIRECT_URI],
        ]);
        if ($id) {
            $config = new Config();
            $config->getFromDB(1);
            $config->update(['id' => 1, 'oauthclients_id' => $id]);
        }
    }

    /**
     * La fila del cliente, o `null` si no hay. Se busca por el id guardado y, si se perdió, por el nombre: el administrador puede
     * haber reinstalado el plugin sin borrar el cliente.
     *
     * @return array<string, mixed>|null
     */
    public static function row(): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $id = Config::oauthClientId();
        $where = $id > 0 ? ['id' => $id] : ['name' => self::NAME];
        $row = $DB->request(['FROM' => OAuthClient::getTable(), 'WHERE' => $where])->current();

        return $row ?: null;
    }

    /** @return array{client_id: string, client_secret: string}|null */
    public static function credentials(): ?array
    {
        $row = self::row();
        if ($row === null || (int) $row['is_active'] !== 1) {
            return null;
        }

        return ['client_id' => (string) $row['identifier'], 'client_secret' => (new GLPIKey())->decrypt((string) $row['secret'])];
    }

    /** El cliente solo vale para lo que la app usa: avisa de lo que el administrador haya ensanchado. */
    public static function drift(): array
    {
        $row = self::row();
        if ($row === null) {
            return [];
        }
        $grants = json_decode((string) $row['grants'], true) ?: [];
        $scopes = json_decode((string) $row['scopes'], true) ?: [];
        $out = [];
        if (array_diff($grants, self::GRANTS) !== []) {
            $out[] = 'grants';
        }
        if (array_diff($scopes, self::SCOPES) !== []) {
            $out[] = 'scopes';
        }

        return $out;
    }

    /**
     * La autorización que trae el parámetro `q` de {@see WEB_ENTRY}: base64url de `/api.php/v<x>/authorize?…`. `null` si es otra
     * cosa: esa página no redirige a ningún otro sitio, ni de este GLPI ni de fuera.
     */
    public static function authorizeTarget(mixed $q): ?string
    {
        if (!is_string($q) || preg_match('#^[A-Za-z0-9_-]{1,4096}$#D', $q) !== 1) {
            return null;
        }
        $target = base64_decode(strtr($q, '-_', '+/'), true);
        if ($target === false || preg_match('#^/api\.php/v\d+(\.\d+)*/authorize\?[A-Za-z0-9%&=+._~*-]+$#D', $target) !== 1) {
            return null;
        }

        return $target;
    }

    /** El login de GLPI con la vuelta a {@see WEB_ENTRY} y ese mismo `q`; `null` si `q` no es una autorización de este GLPI. */
    public static function loginRedirect(mixed $q): ?string
    {
        if (self::authorizeTarget($q) === null) {
            return null;
        }

        return '/?' . http_build_query(['redirect' => self::WEB_ENTRY . '?q=' . $q]);
    }

    /** El idioma pedido (`es_ES`) si este GLPI lo tiene; con cualquier otro, `null` y decide GLPI como siempre. */
    public static function loginLanguage(mixed $lang): ?string
    {
        return is_string($lang) && array_key_exists($lang, Dropdown::getLanguages()) ? $lang : null;
    }

    public static function purge(): void
    {
        $row = self::row();
        if ($row !== null) {
            (new OAuthClient())->delete(['id' => $row['id']], true);
        }
    }
}
