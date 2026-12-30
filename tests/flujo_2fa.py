"""La entrada por el navegador con segundo factor (contrato §18, C-74 y C-75), sin navegador. Va después de `casos.py`,
que entra con la contraseña de `ss2` y no puede si ya tiene segundo factor. Antes, desde tests/:
  podman exec -i <contenedor glpi> sh -c 'cat > /tmp/s.php; cd /var/www/glpi && php /tmp/s.php' < seed_2fa.php"""
import base64, hashlib, hmac, http.cookiejar, re, struct, time
import urllib.error, urllib.parse, urllib.request
from hl import PUERTO, rq

H = f'http://127.0.0.1:{PUERTO}'
SECRETO = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'  # el de seed_2fa.php
FALLOS = []


class SinSalto(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None


def navegador():
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), SinSalto)

    def ir(url, form=None):
        datos = urllib.parse.urlencode(form).encode() if form is not None else None
        try: r = op.open(urllib.request.Request(url if url.startswith('http') else H + url, datos), timeout=20)
        except urllib.error.HTTPError as e: r = e
        return r.status, r.read().decode(errors='replace'), r.headers.get('Location', '')
    return ir


def totp():
    if time.time() % 30 > 25: time.sleep(31 - time.time() % 30)
    h = hmac.new(base64.b32decode(SECRETO), struct.pack('>Q', int(time.time()) // 30), 'sha1').digest()
    o = h[-1] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 10**6)


def entrar(ir, usuario, destino):
    """Login web con `redirect` a [destino]; devuelve adónde manda GLPI al acabar."""
    b = ir('/?' + urllib.parse.urlencode({'redirect': destino}))[1]
    csrf = dict(re.findall(r'name="(_glpi_csrf_token)" value="([^"]+)"', b))  # GLPI 11 lo pide; el 12 no lo pone
    s, b, l = ir('/front/login.php', {'noAUTO': '0', 'redirect': destino, 'login_name': usuario, 'login_password': usuario, 'submit': '', **csrf})
    if 'MFA/Prompt' not in l: return l
    s, b, l = ir(l)
    accion = re.search(r'action="([^"]*MFA/Verify[^"]*)"', b).group(1).replace('&amp;', '&')
    s, b, l = ir(accion, [('totp_code[]', c) for c in totp()] + re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', b))
    return ir(l)[2]


def check(caso, nombre, ok, detalle=''):
    print('ok   ' if ok else 'FALLA', caso, nombre, '' if ok else f'-> {str(detalle)[:300]}')
    if not ok: FALLOS.append(caso)


e1 = rq('GET', 'GappEssentials/OAuthClient')[1]
q = urllib.parse.urlencode(dict(response_type='code', client_id=e1['client_id'], redirect_uri=e1['redirect_uri'], scope='api', state='xyz',
                                code_challenge='x' * 43, code_challenge_method='S256'))
AUTORIZAR = f'/api.php/v2.3/authorize?{q}'
b64 = lambda s: base64.urlsafe_b64encode(s.encode()).rstrip(b'=').decode()
entrada = lambda destino: f'{e1["web_entry"]}?q={b64(destino)}'

for usuario in ('ss1', 'ss2'):  # sin y con segundo factor
    ir = navegador()
    l = entrar(ir, usuario, entrada(AUTORIZAR))
    l2 = ir(l)[2]
    s, b, _ = ir(l2)
    check('C-74', f'{usuario}: del login a la autorización con todos sus parámetros, y sale el consentimiento',
          l == entrada(AUTORIZAR) and l2 == AUTORIZAR and s == 200 and 'name="accept"' in b, (l, l2, s))
l = entrar(navegador(), 'ss2', AUTORIZAR)
print('     (sin la página, con segundo factor GLPI deja:', l[:60] + ')')

ir = navegador()
s, _, l = ir(entrada(AUTORIZAR))
check('C-75', 'sin sesión no redirige: manda al login', s in (302, 401) and '/authorize?' not in l, (s, l))
entrar(ir, 'ss1', '/front/helpdesk.public.php')
malos = ['https://otro.ejemplo/', '//otro.ejemplo/api.php/v2.3/authorize?a=b', '/front/logout.php?a=b', '/api.php/v2.3/authorize', '/api.php/v2.3/authorize/../../x?a=b',
         '/api.php/v2.3/authorize?a=b\r\nX-Mala: 1', '/api.php/v2.3/authorize?a=b\n', '/api.php/v2.3/authorize?a=<script>', '/x/api.php/v2.3/authorize?a=b']
r = [(m, ir(entrada(m))) for m in malos] + [(m, ir(e1['web_entry'] + m)) for m in ('', '?q=', '?q=%%%', '?q[]=a', '?q=' + 'A' * 5000)]
check('C-75b', 'solo lleva a la autorización de ese GLPI: lo demás, 400 y sin `Location`', all(x[0] == 400 and not x[2] for _, x in r), [(m, x[0], x[2]) for m, x in r if x[0] != 400 or x[2]])

# El login en el idioma de la app (contrato §21). El navegador de la prueba pide inglés, o nada: el idioma solo puede venir de `lang`.
login = lambda lang, destino: f'{e1["web_login"]}?' + urllib.parse.urlencode({'lang': lang, 'q': b64(destino)})
# Lleva al login desde la página y no con un 302: Chrome no manda la cookie `Strict` de GLPI en una redirección si la pestaña la abre otra app.
def seguir(ir, url):
    s, b, l = ir(url)
    m = re.search(r'http-equiv="refresh" content="0;url=([^"]+)"', b)
    return m.group(1).replace('&amp;', '&') if s == 200 and not l and m else ''


r = []
for lang, html in (('es_ES', 'es'), ('fr_FR', 'fr'), ('gl_ES', 'gl'), ('pt_PT', 'pt'), ('pt_BR', 'pt'), ('en_GB', 'en'), ('xx_XX', 'en')):
    ir = navegador()
    l = seguir(ir, login(lang, AUTORIZAR))
    b = ir(l)[1] if l else ''
    r.append((lang, f'<html lang="{html}"' in b and entrada(AUTORIZAR).split('?q=')[1] in b))
check('C-77', 'el login sale en el idioma pedido, y con uno desconocido decide GLPI', all(ok for _, ok in r), r)
r = [navegador()(u) for u in (e1['web_login'] + '?lang=es_ES', e1['web_login'] + '?lang[]=es_ES&q[]=a', login('es_ES', 'https://otro.ejemplo/'))]
check('C-77b', 'sin una autorización de ese GLPI, 400 y sin `Location`', all(x[0] == 400 and not x[2] for x in r), [(x[0], x[2]) for x in r])
for usuario in ('ss1', 'ss2'):  # sin y con segundo factor
    ir = navegador()
    seguir(ir, login('es_ES', AUTORIZAR))
    l = entrar(ir, usuario, entrada(AUTORIZAR))
    check('C-77c', f'{usuario}: al entrar desde ahí se llega a la autorización con todos sus parámetros', l == entrada(AUTORIZAR) and ir(l)[2] == AUTORIZAR, l)
# Un navegador que recuerda a ss1 y al que ya se le ha ido la sesión: lo que queda en uno que conserva las cookies tras cerrar sesión en la app.
def recordado():
    tarro = http.cookiejar.CookieJar()
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(tarro), SinSalto)

    def ir(url, form=None):
        try: r = op.open(urllib.request.Request(H + url, urllib.parse.urlencode(form).encode() if form else None), timeout=20)
        except urllib.error.HTTPError as e: r = e
        return r.status, r.read().decode(errors='replace'), r.headers.get('Location', '')
    csrf = dict(re.findall(r'name="(_glpi_csrf_token)" value="([^"]+)"', ir('/')[1]))  # como en `entrar`
    ir('/front/login.php', {'noAUTO': '0', 'login_name': 'ss1', 'login_password': 'ss1', 'login_remember': '1', 'submit': '', **csrf})
    for c in [c for c in tarro if not c.name.endswith('_rememberme')]: tarro.clear(c.domain, c.path, c.name)
    return ir, len(tarro)


ir, n = recordado()
sin_pagina = ir('/')[0]  # control: con la cookie, GLPI entra solo
ir, _ = recordado()
s, b, l = ir(seguir(ir, login('es_ES', AUTORIZAR)))
check('C-77d', 'con «Recuérdame» de otra vez, sale el login y no la persona anterior', n == 1 and sin_pagina == 302 and s == 200 and 'type="password"' in b, (n, sin_pagina, s, l))
print('\nFALLOS:', FALLOS or 'ninguno')
