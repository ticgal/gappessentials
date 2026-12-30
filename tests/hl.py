"""Cliente mínimo de la API de alto nivel para las pruebas (solo stdlib)."""
import json, os, urllib.request, urllib.parse, urllib.error, uuid

PUERTO = os.environ.get('PUERTO', '8201')  # el de reset.sh
X = '' if PUERTO == '8201' else '-' + PUERTO
BASE = f'http://127.0.0.1:{PUERTO}/api.php/'
SEED = json.load(open(f'seed{X}.json'))
OA = SEED['oauth']


def rq(method, path, token=None, body=None, raw=None, ctype=None, v='v2.3/', headers=None):
    h = {'Accept': 'application/json'}
    if token: h['Authorization'] = 'Bearer ' + token
    if headers: h.update(headers)
    data = raw
    if body is not None:
        data = json.dumps(body).encode(); ctype = 'application/json'
    if ctype: h['Content-Type'] = ctype
    try:
        r = urllib.request.urlopen(urllib.request.Request(BASE + v + path, data, h, method=method), timeout=30)
        status, payload, hdr = r.status, r.read(), dict(r.headers)
    except urllib.error.HTTPError as e:
        status, payload, hdr = e.code, e.read(), dict(e.headers)
    try: return status, json.loads(payload), hdr
    except Exception: return status, payload, hdr


def token(user, password, scope='api', grant='password', **extra):
    form = dict(grant_type=grant, client_id=OA['id'], client_secret=OA['secret'], scope=scope, **extra)
    if grant == 'password': form.update(username=user, password=password)
    s, r, _ = rq('POST', 'token', v='', raw=urllib.parse.urlencode(form).encode(), ctype='application/x-www-form-urlencoded')
    assert s == 200, (s, r)
    return r['access_token']


def show(name, res, n=300):
    s, b = res[0], res[1]
    txt = f'{len(b)} bytes' if isinstance(b, bytes) and len(b) > 300 else (b.decode('utf8', 'replace') if isinstance(b, bytes) else json.dumps(b, ensure_ascii=False))
    print(f'{name:44} {s} {txt[:n]}')
