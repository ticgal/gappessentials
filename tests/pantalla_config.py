"""La pantalla de configuración del plugin (Configuración → General → Gapp Essentials), por la web y sin navegador: C-76.
La API no pasa por ella, así que `casos.py` no la ve. Va la última: «renovar el cliente» invalida el que usan los demás scripts.
Uso: [PUERTO=8211] python3 pantalla_config.py"""
import http.cookiejar, re, sys
import urllib.error, urllib.parse, urllib.request
from hl import PUERTO, rq

H = f'http://127.0.0.1:{PUERTO}'
FORM = '/plugins/gappessentials/front/config.form.php'
PESTANA = '/ajax/common.tabs.php?' + urllib.parse.urlencode(
    {'_glpi_tab': 'GlpiPlugin\\Gappessentials\\Config$1', '_target': '/front/config.form.php', '_itemtype': 'Config', 'id': 1})
FALLOS = []


def csrf(b): return dict(re.findall(r'name="(_glpi_csrf_token)" value="([^"]+)"', b))  # GLPI 11 lo pide; el 12 no lo pone


def entrar(usuario):
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def ir(url, form=None):
        datos = urllib.parse.urlencode(form).encode() if form is not None else None
        try: r = op.open(urllib.request.Request(H + url, datos, {'Referer': H + '/front/central.php'}), timeout=40)
        except urllib.error.HTTPError as e: r = e
        return r.status, r.read().decode(errors='replace')
    ir('/front/login.php', {'noAUTO': '0', 'login_name': usuario, 'login_password': usuario, 'submit': '', **csrf(ir('/')[1])})
    s, b = ir('/front/config.form.php')
    if 'ReAuth/Verify' in b:  # GLPI 12 vuelve a pedir la contraseña antes de la configuración
        ir('/ReAuth/Verify', {'user_input': usuario, **csrf(b)})
    return ir


def check(caso, nombre, ok, detalle=''):
    print('ok   ' if ok else 'FALLA', caso, nombre, '' if ok else f'-> {str(detalle)[:300]}')
    if not ok: FALLOS.append(caso)


def origen(b):
    m = re.search(r'name="requesttypes_id".*?</select>', b, re.S)
    m = m and re.search(r'<option[^>]*value="(\d+)"[^>]*selected', m.group(0))
    return int(m.group(1)) if m else 0


adm, tech = entrar('glpi'), entrar('tech1')
s, b = adm(PESTANA)
check('C-76', 'un administrador la ve entera: formulario, código de conexión y QR',
      s == 200 and 'name="update"' in b and 'gappconnect1:' in b and '<svg' in b, (s, len(b)))
nuevo = 3 if origen(b) != 3 else 2
s, _ = adm(FORM, {'id': 1, 'requesttypes_id': nuevo, 'update': '1', **csrf(b)})
s2, b = adm(PESTANA)
check('C-76b', 'guardar el origen de la petición', s == 200 and origen(b) == nuevo, (s, s2, origen(b), nuevo))
s, b2 = tech(PESTANA)
s2, _ = tech(FORM, {'id': 1, 'requesttypes_id': 1, 'update': '1', **csrf(tech('/front/central.php')[1])})
check('C-76c', 'sin derecho de configuración, ni la ve ni guarda',
      'gappconnect1:' not in b2 and s2 == 403 and origen(adm(PESTANA)[1]) == nuevo, (s, s2))
antes = rq('GET', 'GappEssentials/OAuthClient')[1]['client_id']
s, _ = adm(FORM, {'id': 1, 'recreate_client': '1', **csrf(adm(PESTANA)[1])})
r = rq('GET', 'GappEssentials/OAuthClient')
check('C-76d', 'renovar el cliente: E1 da otro', s == 200 and r[0] == 200 and r[1]['client_id'] != antes, (s, r[0]))
print('\nFALLOS:', FALLOS or 'ninguno'); sys.exit(bool(FALLOS))
