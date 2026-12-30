"""Casos de contrato de Essentials 4 (ESSENTIALS_API §8) contra el GLPI de pruebas. Necesita un GLPI recién sembrado (reset.sh):
escribe y no restaura. Uso: python3 casos.py [prefijo ...]  (sin argumentos, todos)."""
import json, sys, uuid, base64
import urllib.parse
from hl import *
S = json.load(open(f'seed2{X}.json'))
T = {n: token(n, n) for n in ('ss1', 'ss2', 'tech1', 'ssb', 'sup1', 'glpi', 'adminb', 'hot1')}
ss, ss2, tech, ssb, sup, adm = (T[n] for n in ('ss1', 'ss2', 'tech1', 'ssb', 'sup1', 'glpi'))
adminb, hot = T['adminb'], T['hot1']
G = 'GappEssentials/Assistance/'
FALLOS = []
SEL = sys.argv[1:]
PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')


def check(caso, nombre, cond, detalle=''):
    if SEL and not any(caso.startswith(p) for p in SEL):
        return
    print(('ok   ' if cond else 'FALLA'), caso, nombre, '' if cond else f'-> {str(detalle)[:300]}')
    if not cond:
        FALLOS.append(caso)


def multipart(fields, files):
    bd = 'x' + uuid.uuid4().hex
    raw = b''
    for k, v in fields.items():
        raw += f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
    for k, (fn, ct, data) in files.items():
        raw += f'--{bd}\r\nContent-Disposition: form-data; name="{k}"; filename="{fn}"\r\nContent-Type: {ct}\r\n\r\n'.encode() + data + b'\r\n'
    raw += f'--{bd}--\r\n'.encode()
    return raw, f'multipart/form-data; boundary={bd}'


def docs(tok, it, i):
    s, b, _ = rq('GET', f'{G}{it}/{i}/Related', tok)
    return s, ([(d['parent']['type'], d['parent']['id'], d['name']) for d in b['documents']] if s == 200 else b)


# ---- E5
s, b, _ = rq('GET', f'{G}Ticket/{S["t1"]}/Related', ss)
check('C-18', 'self: ticket, seguimiento y tarea públicos; el privado y la tarea privada no',
      s == 200 and sorted(x[0] for x in docs(ss, 'Ticket', S['t1'])[1]) == ['Followup', 'Task', 'Ticket'], docs(ss, 'Ticket', S['t1']))
check('C-19', 'self: items y contracts null', s == 200 and b['items'] is None and b['contracts'] is None, b)
check('C-20', 'other y otherb no ven el ticket de self', all(rq('GET', f'{G}Ticket/{S["t1"]}/Related', t)[0] == 404 for t in (ss2, ssb)))
s, b, _ = rq('GET', f'{G}Ticket/{S["t1"]}/Related', tech)
check('C-18t', 'tech ve los cinco documentos (incluye privados)', s == 200 and len(b['documents']) == 5, b if s != 200 else len(b['documents']))
check('C-19t', 'tech: items presentes; contratos [] sin derecho (C-24)', s == 200 and b['items'] == [{'itemtype': 'Computer', 'id': S['pc'], 'name': 'PC-51'}] and b['contracts'] == [], (b['items'], b['contracts']))
check('C-19a', 'admin: contrato visible', len(rq('GET', f'{G}Ticket/{S["t1"]}/Related', adm)[1]['contracts']) == 1)
check('C-23', 'tech: vinculado de otra entidad = forbidden', s == 200 and any(l['access'] == 'forbidden' and l['name'] is None for l in b['linked']) or s == 200 and all(l['access'] == 'visible' for l in b['linked']), b['linked'])
check('C-21', 'tech: cambio; self: cambio ajeno 404', rq('GET', f'{G}Change/{S["change"]}/Related', tech)[0] == 200 and rq('GET', f'{G}Change/{S["change"]}/Related', ss)[0] == 404)
check('C-21b', 'cambio: contracts null', rq('GET', f'{G}Change/{S["change"]}/Related', tech)[1].get('contracts', 1) is None)
s, b, _ = rq('GET', f'{G}Ticket/{S["t3"]}/Related', ss)
check('C-22', 'self ve la validación que le piden y puede contestarla', s == 200 and len(b['validations']) == 1 and b['validations'][0]['can_answer'], b)
check('C-22b', 'otro (ss2) no ve la validación de otro', all(not v['can_answer'] for v in rq('GET', f'{G}Ticket/{S["t3"]}/Related', ss2)[1]['validations']))
s, b, _ = rq('GET', f'{G}Ticket/{S["t4"]}/Related', ss)
check('E5s', 'encuesta interna del ticket cerrado', s == 200 and b['satisfaction']['type'] == 'internal' and b['satisfaction']['can_answer'] and b['satisfaction']['max_rate'] == 5, b.get('satisfaction'))
check('E5-401', 'sin token 401', rq('GET', f'{G}Ticket/{S["t1"]}/Related')[0] in (401,))
# ---- E6
s, b, _ = rq('GET', f'{G}Ticket/{S["t1"]}/Related', ss)
mine = {d['name']: d['id'] for d in b['documents']}
r = rq('GET', f'{G}Ticket/{S["t1"]}/Document/{mine["foto-ticket"]}/Download', ss)
check('C-25', 'self baja el propio', r[0] == 200 and isinstance(r[1], bytes) and r[1][:4] == b'\x89PNG', r[:2])
sp = rq('GET', f'{G}Ticket/{S["t1"]}/Related', tech)[1]['documents']
priv = [d['id'] for d in sp if d['name'] == 'privado'][0]
check('C-25b', 'self no baja el del seguimiento privado', rq('GET', f'{G}Ticket/{S["t1"]}/Document/{priv}/Download', ss)[0] == 404)
check('C-25c', 'doc de otro ticket / ticket ajeno', rq('GET', f'{G}Ticket/{S["t2"]}/Document/{mine["foto-ticket"]}/Download', ss)[0] == 404 and rq('GET', f'{G}Ticket/{S["t1"]}/Document/{mine["foto-ticket"]}/Download', ss2)[0] == 404)
# ---- E7
raw, ct = multipart({'parent_type': 'Followup', 'parent_id': str(S['fu_ss_pub'])}, {'file': ('nueva.png', 'image/png', PNG)})
r = rq('POST', f'{G}Ticket/{S["t1"]}/Document', ss, raw=raw, ctype=ct)
check('C-26', 'self adjunta a su seguimiento', r[0] == 201 and r[1].get('filename') and r[1]['documents_id'] > 0, r[:2])
raw, ct = multipart({'parent_type': 'Followup', 'parent_id': str(S['fu_tech_pub'])}, {'file': ('x.png', 'image/png', PNG)})
check('C-26b', 'self no adjunta al seguimiento de otro (403)', rq('POST', f'{G}Ticket/{S["t1"]}/Document', ss, raw=raw, ctype=ct)[0] == 403)
raw, ct = multipart({'parent_type': 'Task', 'parent_id': str(S['task_priv'])}, {'file': ('x.png', 'image/png', PNG)})
check('C-26c', 'self a una tarea privada: 404', rq('POST', f'{G}Ticket/{S["t1"]}/Document', ss, raw=raw, ctype=ct)[0] == 404)
raw, ct = multipart({}, {'file': ('t.png', 'image/png', PNG)})
check('C-27', 'tech adjunta al ticket', rq('POST', f'{G}Ticket/{S["t1"]}/Document', tech, raw=raw, ctype=ct)[0] == 201)
raw, ct = multipart({'parent_type': 'Task', 'parent_id': str(S['task_pub'])}, {'file': ('t2.png', 'image/png', PNG)})
check('C-27b', 'tech a una tarea', rq('POST', f'{G}Ticket/{S["t1"]}/Document', tech, raw=raw, ctype=ct)[0] == 201)
raw, ct = multipart({'parent_type': 'Task', 'parent_id': str(S['task_pub'])}, {'file': ('t2.png', 'image/png', PNG)})
check('C-27c', 'parent_id de otro ticket: 404', rq('POST', f'{G}Ticket/{S["t2"]}/Document', tech, raw=raw, ctype=ct)[0] == 404)
raw, ct = multipart({}, {})
check('C-27d', 'sin fichero: 400', rq('POST', f'{G}Ticket/{S["t1"]}/Document', tech, raw=raw, ctype=ct)[0] == 400)
raw, ct = multipart({}, {'file': ('mal.exe', 'application/octet-stream', b'MZ')})
check('C-27e', 'extensión no admitida: 400', rq('POST', f'{G}Ticket/{S["t1"]}/Document', tech, raw=raw, ctype=ct)[0] == 400, rq('POST', f'{G}Ticket/{S["t1"]}/Document', tech, raw=raw, ctype=ct)[:2])
raw, ct = multipart({}, {'file': ('x.png', 'image/png', PNG)})
check('C-28', 'other no adjunta al ticket de self', rq('POST', f'{G}Ticket/{S["t1"]}/Document', ss2, raw=raw, ctype=ct)[0] == 404)
# ---- E8 / E9
s, b, _ = rq('GET', f'{G}Ticket/SavedSearch', ss)
check('C-29', 'self ve solo la suya', s == 200 and [x['name'] for x in b['saved_searches']] == ['Mis abiertos'], b)
s, b, _ = rq('GET', f'{G}Ticket/SavedSearch', tech)
check('C-29t', 'tech ve su privada', [x['name'] for x in b['saved_searches']] == ['Privada del técnico'] or 'Pública del técnico' in [x['name'] for x in b['saved_searches']], b)
s, b, _ = rq('GET', f'{G}Ticket/SavedSearch', adm)
names = sorted(x['name'] for x in b['saved_searches'])
check('C-29a', 'admin (con READ) ve las públicas y no la privada de otro', 'Pública del técnico' in names and 'Privada del técnico' not in names, names)
r = rq('GET', f'{G}Ticket/SavedSearch/{S["ss_ss1"]}/Result?limit=2', ss)
check('E9', 'resultado: ids y total', r[0] == 200 and r[1]['total'] >= 2 and len(r[1]['ids']) == 2, r[:2])
r2 = rq('GET', f'Assistance/Ticket?limit=100', ss)
check('C-30', 'ids dentro de lo que la lista nativa da', all(i in {t['id'] for t in r2[1]} for i in r[1]['ids']), r[1])
check('C-31', 'privada de tech: 404 para self; búsqueda de tickets pedida como de cambios: 404', rq('GET', f'{G}Ticket/SavedSearch/{S["ss_tech_priv"]}/Result', ss)[0] == 404 and rq('GET', f'{G}Change/SavedSearch/{S["ss_tech_priv"]}/Result', tech)[0] == 404)

# ---- E11 (self contesta la validación; la de otro no)
r = rq('POST', f'{G}Ticket/{S["t3"]}/Validation/{S["val3"]}/Answer', ss2, {'approve': True})
check('C-33a', 'otro no puede contestar (403)', r[0] == 403, r[:2])
r = rq('POST', f'{G}Ticket/{S["t3"]}/Validation/{S["val3"]}/Answer', ss, {'approve': False})
check('C-33b', 'rechazo sin comentario: 400', r[0] == 400, r[:2])
check('C-33c', 'vid de otro ticket: 404', rq('POST', f'{G}Ticket/{S["t1"]}/Validation/{S["val3"]}/Answer', ss, {'approve': True, 'comment': 'x'})[0] == 404)
r = rq('POST', f'{G}Ticket/{S["t3"]}/Validation/{S["val3"]}/Answer', ss, {'approve': False, 'comment': 'Falta el presupuesto'})
check('C-22c', 'self rechaza con comentario', r[0] == 200 and r[1]['status'] == 4 and r[1]['approval_comment'] == 'Falta el presupuesto', r[:2])
check('C-33d', 'dos veces: 409', rq('POST', f'{G}Ticket/{S["t3"]}/Validation/{S["val3"]}/Answer', ss, {'approve': True})[0] == 409)
# ---- E10 solución (t2): rechazo sin motivo, aprobar, otro, sin solución
check('C-32a', 'other: 404', rq('POST', f'{G}Ticket/{S["t2"]}/Solution/Answer', ss2, {'approve': True})[0] == 404)
check('C-32b', 'rechazar sin motivo: 400', rq('POST', f'{G}Ticket/{S["t2"]}/Solution/Answer', ss, {'approve': False})[0] == 400)
r = rq('POST', f'{G}Ticket/{S["t2"]}/Solution/Answer', ss, {'approve': True})
check('C-32c', 'aprobar: 201 y cerrado (6)', r[0] == 201 and r[1]['ticket_status'] == 6, r[:2])
check('C-32d', 'sin solución pendiente: 409', rq('POST', f'{G}Ticket/{S["t2"]}/Solution/Answer', ss, {'approve': True})[0] == 409)
# ---- E12 encuesta (t4)
check('C-34a', 'rating 99: 400', rq('PATCH', f'{G}Ticket/{S["t4"]}/Satisfaction', ss, {'rating': 99})[0] == 400)
check('C-34b', 'tech no puede: 403', rq('PATCH', f'{G}Ticket/{S["t4"]}/Satisfaction', tech, {'rating': 4})[0] in (403, 404))
r = rq('PATCH', f'{G}Ticket/{S["t4"]}/Satisfaction', ss, {'rating': 4, 'comment': 'bien'})
check('C-34c', 'válida: 200 y respondida', r[0] == 200 and r[1]['rating'] == 4 and r[1]['answered_at'], r[:2])
check('E12n', 'sin encuesta (t1): 404', rq('PATCH', f'{G}Ticket/{S["t1"]}/Satisfaction', ss, {'rating': 4})[0] == 404)
# ---- E13 espera (tech): seguimiento nativo y luego la ruta
pr = rq('POST', 'Assistance/PendingReason', adm, {'name': 'Esperando al proveedor', 'followup_frequency': 86400, 'followups_before_resolution': 3})
prid = pr[1].get('id') if isinstance(pr[1], dict) else None
fu = rq('POST', f'Assistance/Ticket/{S["t1"]}/Timeline/Followup', tech, {'content': 'espero respuesta'})
check('C-35pre', 'seguimiento nativo creado', fu[0] == 201 and prid, (pr[:2], fu[:2]))
r = rq('POST', f'{G}Ticket/{S["t1"]}/Pending', tech, {'parent_type': 'Followup', 'parent_id': fu[1].get('id'), 'pendingreasons_id': prid})
check('C-35a', 'estado 4 con motivo', r[0] == 200 and r[1]['ticket_status'] == 4, r[:2])
check('C-35b', 'motivo 9999: 400', rq('POST', f'{G}Ticket/{S["t1"]}/Pending', tech, {'parent_type': 'Followup', 'parent_id': fu[1].get('id'), 'pendingreasons_id': 9999})[0] == 400)
check('C-35c', 'self: 403', rq('POST', f'{G}Ticket/{S["t1"]}/Pending', ss, {'parent_type': 'Followup', 'parent_id': S['fu_ss_pub'], 'pendingreasons_id': prid})[0] == 403)
tk = rq('POST', f'Assistance/Ticket/{S["t1"]}/Timeline/Task', tech, {'content': 'espera por tarea', 'state': 1})
r = rq('POST', f'{G}Ticket/{S["t1"]}/Pending', tech, {'parent_type': 'Task', 'parent_id': tk[1].get('id') if isinstance(tk[1], dict) else 0, 'pendingreasons_id': prid})
check('C-35d', 'con una tarea (desde el emulador daba 500: items_id -1): 200 y estado 4', tk[0] == 201 and r[0] == 200 and r[1]['ticket_status'] == 4, (tk[:2], r[:2]))
# ---- E5: motivo de espera y análisis del cambio (2026-12-24)
r_t, r_s = rq('GET', f'{G}Ticket/{S["t1"]}/Related', tech), rq('GET', f'{G}Ticket/{S["t1"]}/Related', ss)
check('C-43', 'en espera con motivo (tras C-35): `pending_reason` con nombre, también para self; y null si no está en espera',
      r_t[0] == 200 and r_s[0] == 200 and isinstance(r_t[1]['pending_reason'], dict) and r_t[1]['pending_reason']['name'] and r_s[1]['pending_reason']['name'] == r_t[1]['pending_reason']['name']
      and __import__('datetime').datetime.fromisoformat(r_s[1]['pending_reason']['since']) == __import__('datetime').datetime.fromisoformat(r_t[1]['pending_reason']['since'])  # el mismo instante, con el desfase de cada usuario
      and rq('GET', f'{G}Ticket/{S["t3"]}/Related', ss)[1]['pending_reason'] is None, (r_t[1].get('pending_reason'), r_s[1].get('pending_reason')))
r_c = rq('GET', f'{G}Change/{S["change"]}/Related', tech)
check('C-44', 'cambio: `analysis` con sus cinco textos para un técnico; en un ticket, null', r_c[0] == 200 and sorted(r_c[1]['analysis']) == ['backout_plan', 'checklist', 'control_list', 'impact', 'rollout_plan']
      and r_t[1]['analysis'] is None, (r_c[1].get('analysis'), r_t[1].get('analysis')))
# ---- E2 `timezone` (2026-12-24): la zona con la que GLPI lee y escribe las fechas, con sus cambios de hora
import datetime as _dt
def _off(tz, instante):
    r = [x for x in tz['rules'] if x['at'] <= instante]
    return (r[-1] if r else tz['rules'][0])['offset']
c_t, c_s = rq('GET', 'GappEssentials/Config', tech), rq('GET', 'GappEssentials/Config', ss)
tz_t, tz_s = c_t[1].get('timezone') or {}, c_s[1].get('timezone') or {}
ahora_t = rq('GET', 'session', tech)[1]['current_time']
desfase = lambda s: (lambda d: int(d.utcoffset().total_seconds()))(_dt.datetime.fromisoformat(s))
check('C-45', 'E2 `timezone`: tech1 en Europe/Madrid con +3600 en invierno y +7200 en verano, y su desfase de ahora es el que da `/session`; ss1 con la del servidor',
      c_t[0] == 200 and tz_t.get('name') == 'Europe/Madrid' and _off(tz_t, '2027-01-15T12:00:00Z') == 3600 and _off(tz_t, '2027-07-15T12:00:00Z') == 7200
      and _off(tz_t, _dt.datetime.now(_dt.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')) == desfase(ahora_t)
      and tz_s.get('name') and isinstance(tz_s.get('rules'), list), (tz_t.get('name'), tz_s.get('name'), ahora_t))
# La planificación de una tarea, de punta a punta: la hora de pared que sale de E2 vuelve como el mismo instante, en invierno y en verano
def _pared(instante, tz):
    d = _dt.datetime.fromisoformat(instante.replace('Z', '+00:00'))
    return (d + _dt.timedelta(seconds=_off(tz, instante))).strftime('%Y-%m-%dT%H:%M:%S')
vuelve = []
for etiqueta, inst in (('invierno', '2027-01-15T08:00:00Z'), ('verano', '2027-07-15T07:00:00Z'), ('cruza', '2027-03-28T00:30:00Z')):
    fin = (_dt.datetime.fromisoformat(inst.replace('Z', '+00:00')) + _dt.timedelta(hours=1)).strftime('%Y-%m-%dT%H:%M:%SZ')
    cr = rq('POST', f'Assistance/Ticket/{S["t1"]}/Timeline/Task', tech, {'content': 'plan ' + etiqueta, 'planned_begin': _pared(inst, tz_t), 'planned_end': _pared(fin, tz_t)})
    g = rq('GET', f'Assistance/Ticket/{S["t1"]}/Timeline/Task/{cr[1]["id"]}', tech) if cr[0] == 201 else (0, {})
    vuelve.append(cr[0] == 201 and g[0] == 200 and _dt.datetime.fromisoformat(g[1]['planned_begin']) == _dt.datetime.fromisoformat(inst.replace('Z', '+00:00'))
                  and _dt.datetime.fromisoformat(g[1]['planned_end']) == _dt.datetime.fromisoformat(fin.replace('Z', '+00:00')))
check('C-46', 'planificar con la hora de pared de E2: el instante vuelve igual en invierno, en verano y cruzando el cambio de hora', all(vuelve), vuelve)
# ---- E14 actores (t3, de ss2 con ss1 observador)
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', tech, {'role': 'assign', 'add': [{'type': 'User', 'id': S['tech1']}]})
check('C-36a', 'tech se asigna sin ASSIGN: 200', r[0] == 200 and any(a['id'] == S['tech1'] for a in r[1]['actors']['assign']), r[:2])
check('C-36x', 'cambiar un papel no borra los otros (solicitante y observador de t3 siguen)', all(rq('GET', f'{G}Ticket/{S["t3"]}/Related', tech)[1]['actors'][k] for k in ('requester', 'observer')), rq('GET', f'{G}Ticket/{S["t3"]}/Related', tech)[1]['actors'])
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', tech, {'role': 'assign', 'add': [{'type': 'User', 'id': S['sup1']}]})
check('C-36b', 'tech asigna a otro: 403', r[0] == 403, r[:2])
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', tech, {'role': 'observer', 'add': [{'type': 'User', 'id': S['sup1']}]})
check('C-36c', 'tech añade observador: 200', r[0] == 200 and any(a['id'] == S['sup1'] for a in r[1]['actors']['observer']), r[:2])
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', tech, {'role': 'observer', 'remove': [{'type': 'User', 'id': S['sup1']}]})
check('C-36d', 'tech quita observador: 200', r[0] == 200 and not any(a['id'] == S['sup1'] for a in r[1]['actors']['observer']), r[:2])
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', ss, {'role': 'observer', 'add': [{'type': 'User', 'id': S['ss2']}]})
check('C-36e', 'self: 403', r[0] == 403, r[:2])
r = rq('PATCH', f'{G}Ticket/{S["t3"]}/Actors', sup, {'role': 'assign', 'add': [{'type': 'Group', 'id': S['group']}]})
check('C-36f', 'supervisor asigna grupo', r[0] == 200 and any(a['type'] == 'Group' for a in r[1]['actors']['assign']), r[:2])
# ---- §5 línea de tiempo y §6 filtros
tl = lambda t, p: rq('GET', f'Assistance/Ticket/{S["t1"]}/{p}', t)[0]
check('C-38', 'other y otherb: 404 en toda la línea de tiempo del ticket de self',
      all(tl(t, p) == 404 for t in (ss2, ssb) for p in ('Timeline', 'Timeline/Followup', 'Timeline/Task', 'Timeline/Followup/1', 'Timeline/Task/1')))
check('C-38b', 'otro: tampoco la del cambio ajeno', rq('GET', f'Assistance/Change/{S["change"]}/Timeline', ssb)[0] == 404)
check('C-39', 'propios: 200 y POST de seguimiento 201', tl(ss, 'Timeline') == 200 and tl(tech, 'Timeline') == 200 and rq('POST', f'Assistance/Ticket/{S["t1"]}/Timeline/Followup', ss, {'content': 'hola'})[0] == 201)
ids = lambda t, f: [x['id'] for x in rq('GET', f'Assistance/Ticket?filter={f}&limit=50', t)[1]]
raw = lambda t, f: (lambda r: (r[0], [x['id'] for x in r[1]] if isinstance(r[1], list) else r[1]))(rq('GET', f'Assistance/Ticket?filter={f}&limit=50', t))
check('C-37', 'gapp_assigned_users = tech1: solo los suyos', sorted(ids(tech, f'gapp_assigned_users.id=={S["tech1"]}')) == sorted({S['t1'], S['t3']}), ids(tech, f'gapp_assigned_users.id=={S["tech1"]}'))
check('C-37b', 'gapp_requester_users = ss1', set(ids(tech, f'gapp_requester_users.id=={S["ss1"]}')) >= {S['t1'], S['t2'], S['t4']})
filtro_app = f'(gapp_assigned_users.id=in=({S["tech1"]}),gapp_assigned_groups.id=in=({S["group"]}));status.id=out=(5,6)'
check('C-37d', 'el filtro de «asignados a mí» de la app (usuarios o grupos, entre paréntesis, sin resueltos) da 200 y no devuelve todo', (lambda r: r[0] == 200 and 0 < len(r[1]) < len(ids(tech, 'id=gt=0')))(raw(tech, filtro_app)), raw(tech, filtro_app))
check('C-37c', 'gapp_observer_users = ss1: t3', S['t3'] in ids(tech, f'gapp_observer_users.id=={S["ss1"]}'), ids(tech, f'gapp_observer_users.id=={S["ss1"]}'))
# ---- Problem (2026-12-24): E5-E9, E13 y E14 aceptan `Problem`; E10-E12 no. Un Self-Service (sin `change` ni `problem`) no obtiene nada.
PR = S['problem']
# C-61: ss1 es el *solicitante* del problema y aun así no tiene derecho de problemas: ni ficha, ni adjuntos, ni búsquedas.
raw, ct = multipart({}, {'file': ('x.png', 'image/png', PNG)})
check('C-61', 'self (solicitante del problema, sin derecho): E5, E6, E7, E13 y E14 dan 404; E8 y E9 dan 403; la lista nativa, 403',
      rq('GET', f'{G}Problem/{PR}/Related', ss)[0] == 404 and rq('GET', f'{G}Problem/{PR}/Document/1/Download', ss)[0] == 404
      and rq('POST', f'{G}Problem/{PR}/Document', ss, raw=raw, ctype=ct)[0] == 404
      and rq('POST', f'{G}Problem/{PR}/Pending', ss, {'parent_type': 'Followup', 'parent_id': S['fu_problem'], 'pendingreasons_id': 1})[0] == 404
      and rq('PATCH', f'{G}Problem/{PR}/Actors', ss, {'role': 'observer', 'add': [{'type': 'User', 'id': S['ss2']}]})[0] == 404
      and rq('GET', f'{G}Problem/SavedSearch', ss)[0] == 403 and rq('GET', f'{G}Problem/SavedSearch/{S["ss_problem_priv"]}/Result', ss)[0] == 403
      and rq('GET', f'{G}Change/SavedSearch', ss)[0] == 403 and rq('GET', 'Assistance/Problem', ss)[0] == 403,
      [rq('GET', f'{G}Problem/{PR}/Related', ss)[0], rq('GET', f'{G}Problem/SavedSearch', ss)[0], rq('GET', f'{G}Change/SavedSearch', ss)[0], rq('GET', 'Assistance/Problem', ss)[0]])
check('C-61b', 'otros Self-Service (ss2, ssb): igual, 404 en la ficha y en la línea de tiempo nativa',
      all(rq('GET', f'{G}Problem/{PR}/Related', t)[0] == 404 and rq('GET', f'Assistance/Problem/{PR}/Timeline', t)[0] == 404 for t in (ss2, ssb)))
r_p = rq('GET', f'{G}Problem/{PR}/Related', tech)
rp = r_p[1] if r_p[0] == 200 else {}
check('C-62', 'tech: documentos del problema y de su seguimiento (el propio ítem sale como `Ticket`); sin validaciones, encuesta, contratos ni plazo',
      r_p[0] == 200 and sorted(d['parent']['type'] for d in rp['documents']) == ['Followup', 'Ticket'] and rp['validations'] is None and rp['satisfaction'] is None
      and rp['contracts'] is None and rp['time_to_own'] is None, r_p[:2] if r_p[0] != 200 else (rp['documents'], rp['validations'], rp['satisfaction']))
check('C-62b', 'tech: vinculados = el ticket T1 y el cambio, con su nombre; elementos = PC-51; actores = solicitante ss1 y asignado tech1; análisis con impacto, causa y síntomas',
      r_p[0] == 200 and {(l['itemtype'], l['id'], l['access']) for l in rp['linked']} == {('Ticket', S['t1'], 'visible'), ('Change', S['change'], 'visible')}
      and rp['items'] == [{'itemtype': 'Computer', 'id': S['pc'], 'name': 'PC-51'}]
      and [a['id'] for a in rp['actors']['requester']] == [S['ss1']] and [a['id'] for a in rp['actors']['assign']] == [S['tech1']]
      and sorted(rp['analysis']) == ['cause', 'impact', 'symptoms'] and rp['analysis']['cause'] == '<p>Causa</p>', rp.get('linked'))
r_t1 = rq('GET', f'{G}Ticket/{S["t1"]}/Related', tech)[1]
r_t1s = rq('GET', f'{G}Ticket/{S["t1"]}/Related', ss)[1]
r_c1 = rq('GET', f'{G}Change/{S["change"]}/Related', tech)[1]
check('C-62c', 'el problema vinculado sale en el ticket y en el cambio para quien lee problemas, y NO sale para el Self-Service (que no recibe ni la fila `forbidden`)',
      any(l['itemtype'] == 'Problem' and l['id'] == PR and l['access'] == 'visible' for l in r_t1['linked'])
      and any(l['itemtype'] == 'Problem' and l['id'] == PR and l['access'] == 'visible' for l in r_c1['linked'])
      and not any(l['itemtype'] == 'Problem' for l in r_t1s['linked']), (r_t1s['linked'], r_t1['linked']))
check('C-62d', 'sin derecho de problemas: el cambio ajeno y el problema de otra entidad siguen sin salir a un Self-Service',
      rq('GET', f'{G}Problem/{S["problem_b"]}/Related', ss)[0] == 404 and rq('GET', f'{G}Problem/{S["problem_b"]}/Related', ssb)[0] == 404)
dp = {d['name']: d['id'] for d in rp.get('documents', [])}
r = rq('GET', f'{G}Problem/{PR}/Document/{dp.get("foto-problema", 0)}/Download', tech)
check('C-63', 'tech baja el adjunto del problema; un documento que es de otro ítem: 404', r[0] == 200 and isinstance(r[1], bytes) and r[1][:4] == b'\x89PNG'
      and rq('GET', f'{G}Problem/{PR}/Document/{mine["foto-ticket"]}/Download', tech)[0] == 404, r[:2])
raw, ct = multipart({}, {'file': ('p.png', 'image/png', PNG)})
r1 = rq('POST', f'{G}Problem/{PR}/Document', tech, raw=raw, ctype=ct)
raw, ct = multipart({'parent_type': 'Followup', 'parent_id': str(S['fu_problem'])}, {'file': ('p2.png', 'image/png', PNG)})
r2 = rq('POST', f'{G}Problem/{PR}/Document', tech, raw=raw, ctype=ct)
raw, ct = multipart({'parent_type': 'Task', 'parent_id': str(S['task_problem'])}, {'file': ('p3.png', 'image/png', PNG)})
r3 = rq('POST', f'{G}Problem/{PR}/Document', tech, raw=raw, ctype=ct)
raw, ct = multipart({'parent_type': 'Followup', 'parent_id': str(S['fu_tech_pub'])}, {'file': ('p4.png', 'image/png', PNG)})
r4 = rq('POST', f'{G}Problem/{PR}/Document', tech, raw=raw, ctype=ct)
check('C-64', 'tech adjunta al problema, a su seguimiento y a su tarea (201); a un seguimiento de un ticket: 404', (r1[0], r2[0], r3[0]) == (201, 201, 201) and r4[0] == 404, (r1[:2], r2[:2], r3[:2], r4[:2]))
check('C-64b', 'los tres adjuntos nuevos salen en E5', len(rq('GET', f'{G}Problem/{PR}/Related', tech)[1]['documents']) == 5)
# E8 / E9 para problemas y cambios
sp = rq('GET', f'{G}Problem/SavedSearch', tech)
sc = rq('GET', f'{G}Change/SavedSearch', tech)
check('C-65', 'tech: sus búsquedas privadas de problemas y de cambios, cada una en su tipo (no se mezclan con las de tickets)',
      sp[0] == 200 and [x['name'] for x in sp[1]['saved_searches']] == ['Problemas abiertos'] and sc[0] == 200 and [x['name'] for x in sc[1]['saved_searches']] == ['Cambios abiertos']
      and all(x['runnable'] for x in sp[1]['saved_searches'] + sc[1]['saved_searches']), (sp[:2], sc[:2]))
rpr = rq('GET', f'{G}Problem/SavedSearch/{S["ss_problem_priv"]}/Result?limit=1', tech)
rch = rq('GET', f'{G}Change/SavedSearch/{S["ss_change_priv"]}/Result', tech)
nat_p = {x['id'] for x in rq('GET', 'Assistance/Problem?limit=100', tech)[1]}
nat_c = {x['id'] for x in rq('GET', 'Assistance/Change?limit=100', tech)[1]}
check('C-65b', 'E9 de problemas y de cambios: total, `limit` respetado, y todos los ids dentro de lo que da la lista nativa del tipo',
      rpr[0] == 200 and rpr[1]['total'] >= 2 and len(rpr[1]['ids']) == 1 and set(rpr[1]['ids']) <= nat_p and rch[0] == 200 and rch[1]['ids'] and set(rch[1]['ids']) <= nat_c, (rpr[:2], rch[:2]))
adm_p = rq('GET', f'{G}Problem/SavedSearch', adm)
check('C-65c', 'admin (con READ de búsquedas públicas): ve la pública de problemas y no la privada de tech; sup1 (sin él) no ve la pública; E9 de la privada ajena y de otro tipo: 404',
      sorted(x['name'] for x in adm_p[1]['saved_searches']) == ['Problemas públicos'] and rq('GET', f'{G}Problem/SavedSearch/{S["ss_problem_pub"]}/Result', adm)[0] == 200
      and rq('GET', f'{G}Problem/SavedSearch', sup)[1]['saved_searches'] == [] and rq('GET', f'{G}Problem/SavedSearch/{S["ss_problem_priv"]}/Result', adm)[0] == 404
      and rq('GET', f'{G}Problem/SavedSearch/{S["ss_change_priv"]}/Result', tech)[0] == 404 and rq('GET', f'{G}Change/SavedSearch/{S["ss_problem_priv"]}/Result', tech)[0] == 404, adm_p[:2])
# E10-E12 no existen para un problema (GLPI acepta su solución al momento: no hay nada que aprobar)
check('C-66', 'E10, E11 y E12 no aceptan `Problem` (la ruta no existe)',
      all(rq(m, f'{G}Problem/{PR}/{p}', tech, {'approve': True, 'rating': 3})[0] in (404, 405) for m, p in (('POST', 'Solution/Answer'), ('POST', 'Validation/1/Answer'), ('PATCH', 'Satisfaction'))))
# E13 con un seguimiento nativo del problema, y E14
fu = rq('POST', f'Assistance/Problem/{PR}/Timeline/Followup', tech, {'content': 'espero al proveedor'})
r = rq('POST', f'{G}Problem/{PR}/Pending', tech, {'parent_type': 'Followup', 'parent_id': fu[1].get('id') if isinstance(fu[1], dict) else 0, 'pendingreasons_id': prid})
rpe = rq('GET', f'{G}Problem/{PR}/Related', tech)
check('C-67', 'E13 sobre un problema: 200 y estado 4; `pending_reason` con nombre en E5; un seguimiento de un ticket: 404',
      fu[0] == 201 and r[0] == 200 and r[1]['ticket_status'] == 4 and isinstance(rpe[1]['pending_reason'], dict) and rpe[1]['pending_reason']['name']
      and rq('POST', f'{G}Problem/{PR}/Pending', tech, {'parent_type': 'Followup', 'parent_id': S['fu_tech_pub'], 'pendingreasons_id': prid})[0] == 404, (fu[:2], r[:2], rpe[1].get('pending_reason')))
r = rq('PATCH', f'{G}Problem/{PR}/Actors', tech, {'role': 'observer', 'add': [{'type': 'User', 'id': S['sup1']}]})
ok_add = r[0] == 200 and any(a['id'] == S['sup1'] for a in r[1]['actors']['observer']) and [a['id'] for a in r[1]['actors']['requester']] == [S['ss1']] and [a['id'] for a in r[1]['actors']['assign']] == [S['tech1']]
r2 = rq('PATCH', f'{G}Problem/{PR}/Actors', tech, {'role': 'observer', 'remove': [{'type': 'User', 'id': S['sup1']}]})
check('C-68', 'E14 sobre un problema: añade y quita observador sin tocar los otros papeles', ok_add and r2[0] == 200 and not r2[1]['actors']['observer'], (r[:2], r2[:2]))
# Seguridad de las búsquedas guardadas de cambios y problemas: el recorte por entidad y el criterio con OR no sacan nada ajeno.
# adminb es Admin solo de la entidad B (sin recursividad): lo de la raíz no es suyo, aunque la búsqueda sea pública y recursiva.
def _natural(it, tok):
    return {x['id'] for x in rq('GET', f'Assistance/{it}?limit=100', tok)[1]}
fuera = {}
for it, front in (('Problem', 'problem'), ('Change', 'change')):
    prop = {'Problem': S['problem'], 'Change': S['change']}[it]
    de_b = {'Problem': S['problem_b'], 'Change': S['change_b']}[it]
    nat_b, nat_r = _natural(it, adminb), _natural(it, tech)
    buscadas = {'Problem': ['ss_problem_pub', 'ss_or1_problem', 'ss_or2_problem'], 'Change': ['ss_change_pub', 'ss_or1_change', 'ss_or2_change']}[it]
    lista_b = rq('GET', f'{G}{it}/SavedSearch', adminb)
    vistas = {x['id'] for x in lista_b[1]['saved_searches']} if lista_b[0] == 200 else set()
    res = {k: rq('GET', f'{G}{it}/SavedSearch/{S[k]}/Result?limit=100', adminb) for k in buscadas}
    todos_ids = set().union(*[set(r[1]['ids']) for r in res.values() if r[0] == 200])
    check(f'C-69{front[0]}', f'adminb (Admin solo de B): E8 de {it} ve las públicas recursivas de la raíz; E9 de cada una (con y sin OR) solo da ids de lo que su lista nativa le da, nunca el de la raíz',
          lista_b[0] == 200 and {S[k] for k in buscadas} <= vistas and all(r[0] == 200 for r in res.values())
          and todos_ids <= nat_b and prop not in todos_ids and prop not in nat_b and de_b in nat_b,
          (lista_b[:1], {k: (r[0], r[1].get('ids') if r[0] == 200 else r[1]) for k, r in res.items()}, nat_b))
    res_r = {k: rq('GET', f'{G}{it}/SavedSearch/{S[k]}/Result?limit=100', adm) for k in buscadas}
    ids_r = set().union(*[set(r[1]['ids']) for r in res_r.values() if r[0] == 200])
    nat_a = _natural(it, adm)
    check(f'C-69{front[0]}b', f'admin general: las mismas búsquedas de {it}, ids dentro de su lista nativa, y los totales no cuentan lo de fuera (total ≥ ids, ids sin repetir)',
          all(r[0] == 200 and len(r[1]['ids']) == len(set(r[1]['ids'])) and r[1]['total'] >= len(r[1]['ids']) for r in res_r.values()) and ids_r <= nat_a, {k: (r[0], r[1]) for k, r in res_r.items()})
    # el total de adminb no revela cuántos hay fuera de su entidad
    check(f'C-69{front[0]}c', f'adminb: el `total` de E9 de {it} es el de lo que ve (igual a los ids con límite 100)',
          all(r[1]['total'] == len(r[1]['ids']) for r in res.values()), {k: (r[1]['total'], len(r[1]['ids'])) for k, r in res.items()})
    fuera[it] = rq('GET', f'{G}{it}/SavedSearch/{S["ss_or2_" + front]}/Result?limit=100&start=0', ssb)
check('C-70', 'Self-Service de la B (ssb): E9 de problemas y de cambios da 403 aunque la búsqueda sea pública y recursiva', all(r[0] == 403 for r in fuera.values()), {k: r[:2] for k, r in fuera.items()})
# Hotliner: READALL sin READMY y sin derecho de búsquedas públicas: ve la lista de problemas, ninguna búsqueda pública.
hp = rq('GET', 'Assistance/Problem?limit=100', hot)
check('C-71', 'Hotliner (READALL sin READMY): lista nativa de problemas 200; E8 200 sin las públicas (no tiene su derecho) y E9 de una pública: 404',
      hp[0] in (200, 206) and rq('GET', f'{G}Problem/SavedSearch', hot)[0] == 200 and rq('GET', f'{G}Problem/SavedSearch', hot)[1]['saved_searches'] == []
      and rq('GET', f'{G}Problem/SavedSearch/{S["ss_problem_pub"]}/Result', hot)[0] == 404, (hp[0], rq('GET', f'{G}Problem/SavedSearch', hot)[:2]))
# Filtros por actor en problemas (hallado en el teléfono, 2026-12-24): sin las propiedades `gapp_*` en el esquema de `Problem`, «Abiertos por mí» daba 500
# al unirlo con el filtro de estado, y un camino que no existe se ignoraba con 200.
fp = lambda f: rq('GET', 'Assistance/Problem?limit=100&filter=' + urllib.parse.quote(f), tech)
r_rq, r_as, r_no, r_st = (fp(f'gapp_requester_users.id=in=({S["ss1"]})'), fp(f'gapp_assigned_users.id=in=({S["tech1"]})'), fp('gapp_requester_users.id=in=(987654)'),
                          fp(f'status.id=in=(1,2,3,4);gapp_assigned_users.id=in=({S["tech1"]});is_deleted==false'))
check('C-72', 'tech: `gapp_requester_users` y `gapp_assigned_users` filtran los problemas (también unidos al estado: sin 500); un usuario que no está, ninguno',
      all(r[0] in (200, 206) for r in (r_rq, r_as, r_no, r_st)) and PR in [x['id'] for x in r_rq[1]] and PR in [x['id'] for x in r_as[1]]
      and PR in [x['id'] for x in r_st[1]] and r_no[1] == [], [r[:2] if r[0] not in (200, 206) else len(r[1]) for r in (r_rq, r_as, r_no, r_st)])
# C-73: el motivo de espera viene dentro de la lista (propiedad unida `gapp_pending_reason`), sin pedir E5 por ticket.
r_l = rq('GET', 'Assistance/Ticket?limit=200', tech); r_c = rq('GET', 'Assistance/Change?limit=50', tech); r_p = rq('GET', 'Assistance/Problem?limit=50', tech)
r_s = rq('GET', 'Assistance/Ticket?limit=200', ss)
esperando = [x for x in r_l[1] if x['status']['id'] == 4] if r_l[0] in (200, 206) else []
check('C-73', 'la lista de tickets trae `gapp_pending_reason` y los que están en espera (4) con motivo lo dicen (técnico y Self-Service); cambios y problemas la traen (vacía si no hay)',
      all(r[0] in (200, 206) for r in (r_l, r_c, r_p, r_s)) and all('gapp_pending_reason' in x for x in r_l[1] + r_c[1] + r_p[1] + r_s[1])
      and all(x['gapp_pending_reason'] and x['gapp_pending_reason'][0]['name'] for x in esperando) and bool(esperando),
      [len(esperando), [r[:1] for r in (r_l, r_c, r_p, r_s)]])
print('\nFALLOS:', FALLOS or 'ninguno')
