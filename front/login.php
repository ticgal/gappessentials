<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Gappessentials\OAuthClientManager;

/**
 * El login de GLPI en el idioma de la app (contrato §21): apunta el idioma en la sesión del navegador y lleva al login, que vuelve a
 * {@see OAuthClientManager::WEB_ENTRY} al entrar.
 *
 * Existe porque GLPI elige el idioma de su login por el `Accept-Language` del navegador, que la app no puede cambiar. Es pública,
 * como el propio login (`setup.php`): no lee ni escribe nada más, y solo redirige a este GLPI. El idioma del usuario manda en
 * cuanto entra: GLPI lo pone al abrir la sesión.
 *
 * **Lleva al login desde la propia página y no con un 302**: la cookie de sesión de GLPI es `SameSite=Strict`, y Chrome no la manda en una
 * redirección del servidor cuando la pestaña la ha abierto otra aplicación. El login empezaría otra sesión, sin el idioma (visto en Android, 2026-12-30).
 *
 * Por lo mismo **suelta la cookie de «Recuérdame»**: desde aquí sí viaja, y GLPI metería a la persona anterior sin enseñar el login. Entrar desde la
 * app es siempre identificarse; tras cerrar sesión, así se puede entrar con otro usuario.
 *
 * @var array $CFG_GLPI
 */
global $CFG_GLPI;

$redirect = OAuthClientManager::loginRedirect($_GET['q'] ?? null);
if ($redirect === null) {
    throw new BadRequestHttpException();
}

$language = OAuthClientManager::loginLanguage($_GET['lang'] ?? null);
if ($language !== null && !Session::getLoginUserID()) {
    $_SESSION['glpilanguage'] = $language;
}

if (!Session::getLoginUserID()) {
    // GLPI 11 no tiene ese método: la llama con el nombre de la sesión delante.
    $remember = method_exists(Auth::class, 'getRememberMeCookieName') ? Auth::getRememberMeCookieName() : session_name() . '_rememberme';
    setcookie($remember, '', [
        'expires'  => 1,
        'path'     => ini_get('session.cookie_path'),
        'domain'   => ini_get('session.cookie_domain'),
        'secure'   => filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN),
        'httponly' => true,
        'samesite' => ini_get('session.cookie_samesite'),
    ]);
}

$url = htmlspecialchars($CFG_GLPI['root_doc'] . $redirect, ENT_QUOTES);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
    . '<meta http-equiv="refresh" content="0;url=' . $url . '"><title>GLPI</title></head>'
    . '<body><noscript><a href="' . $url . '">GLPI</a></noscript></body></html>';
