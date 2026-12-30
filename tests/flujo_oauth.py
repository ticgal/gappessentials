"""authorization_code + PKCE contra el cliente que crea el plugin (sin navegador: se inicia sesión en la web con cookies)."""
import base64, hashlib, http.cookiejar, json, os, re, urllib.parse, urllib.request, urllib.error
from hl import *

H = 'http://127.0.0.1:8201'
cj = http.cookiejar.CookieJar()
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj), NoRedirect)

def go(url, data=None, headers=None):
    try:
        r = op.open(urllib.request.Request(url, data, headers or {}), timeout=30); return r.status, r.read().decode(), dict(r.headers)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode(), dict(e.headers)

c = rq('GET', 'GappEssentials/OAuthClient')[1]
cid, sec, red = c['client_id'], c['client_secret'], c['redirect_uri']
ver = base64.urlsafe_b64encode(os.urandom(40)).rstrip(b'=').decode()
chal = base64.urlsafe_b64encode(hashlib.sha256(ver.encode()).digest()).rstrip(b'=').decode()
q = urllib.parse.urlencode(dict(response_type='code', client_id=cid, redirect_uri=red, scope='api', state='xyz', code_challenge=chal, code_challenge_method='S256'))
s, body, h = go(f'{H}/api.php/authorize?{q}')
print('authorize sin sesión:', s, h.get('Location', '')[:120])
go(f'{H}/')
form = {'noAUTO': '0', 'redirect': '', 'login_name': 'ss1', 'login_password': 'ss1', 'login_remember': 'on', 'submit': ''}
s, b, h = go(f'{H}/front/login.php', urllib.parse.urlencode(form).encode(), {'Content-Type': 'application/x-www-form-urlencoded'})
print('login web:', s, h.get('Location', '')[:100])
s, b, h = go(f'{H}/api.php/authorize?{q}')
print('authorize con sesión:', s, h.get('Location', '')[:200], '' if s != 200 else re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', b))[:300])
if s == 200:
    print('inputs:', re.findall(r'<(?:input|button)[^>]*>', b)[:8])
    csrf = re.search(r'name="_glpi_csrf_token" value="([^"]+)"', b) or re.search(r'csrf[_-]token"? content="([^"]+)"', b)
    data = {'accept': ''}
    if csrf: data['_glpi_csrf_token'] = csrf.group(1)
    s, b2, h2 = go(f'{H}/api.php/authorize?{q}', urllib.parse.urlencode(data).encode(), {'Content-Type': 'application/x-www-form-urlencoded'})
    loc = h2.get('Location', ''); print('accept:', s, loc[:130])
    if loc.startswith(red):
        qs = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query); code = qs['code'][0]; print('state ok:', qs.get('state') == ['xyz'])
        def tk(**f):
            form = dict(client_id=cid, client_secret=sec, **f)
            s_, r_, _ = rq('POST', 'token', v='', raw=urllib.parse.urlencode(form).encode(), ctype='application/x-www-form-urlencoded'); return s_, r_
        s_, r_ = tk(grant_type='authorization_code', code=code, redirect_uri=red, code_verifier='x' * 50); print('canje con verifier malo:', s_, str(r_)[:100])
        s_, r_ = tk(grant_type='authorization_code', code=code, redirect_uri=red, code_verifier=ver); print('canje con PKCE bueno:', s_, list(r_) if isinstance(r_, dict) else r_)
        if s_ == 200:
            a, rt = r_['access_token'], r_['refresh_token']
            print('sesión del token:', rq('GET', 'session', a)[1].get('name'), '| lista:', rq('GET', 'Assistance/Ticket?limit=1', a)[0])
            s2, r2 = tk(grant_type='refresh_token', refresh_token=rt, scope='api'); print('refresh:', s2, list(r2) if isinstance(r2, dict) else r2)
        print('password grant:', tk(grant_type='password', username='ss1', password='ss1', scope='api'))
        print('client_credentials:', tk(grant_type='client_credentials', scope='api'))
        print('scope graphql pedido:', tk(grant_type='client_credentials', scope='graphql')[0])
