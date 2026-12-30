import uuid, base64, json
from hl import *
ss = token('ss1', 'ss1'); ss2 = token('ss2', 'ss2'); adm = token('glpi', 'glpi')
cats = rq('GET', 'Dropdowns/ITILCategory?limit=5', adm)[1]
show('E3 category (ss1)', rq('GET', 'GappEssentials/Assistance/Ticket/Options/category?type=1', ss))
show('E3 category type=2 (ss1)', rq('GET', 'GappEssentials/Assistance/Ticket/Options/category?type=2', ss))
show('E3 location (ss1)', rq('GET', 'GappEssentials/Assistance/Ticket/Options/location', ss))
show('E3 filtro', rq('GET', 'GappEssentials/Assistance/Ticket/Options/category?filter=impre', ss))
cid = rq('GET', 'GappEssentials/Assistance/Ticket/Options/category?type=1', ss)[1]['items'][0]['id']
rid = str(uuid.uuid4())
b = {'request_id': rid, 'content': '<p>No imprime</p>', 'type': 1, 'category': cid, 'urgency': 4}
r = rq('POST', 'GappEssentials/Assistance/Ticket', ss, b); show('E4 crear', r)
show('E4 reintento mismo request_id', rq('POST', 'GappEssentials/Assistance/Ticket', ss, b))
tid = r[1]['id']
show('ticket nativo: team + categoría', (lambda x: (x[0], {k: x[1].get(k) for k in ('name', 'urgency', 'category', 'team')}))(rq('GET', f'Assistance/Ticket/{tid}', ss)), 400)
show('ss2 no lo ve', rq('GET', f'Assistance/Ticket/{tid}', ss2), 100)
show('sin content', rq('POST', 'GappEssentials/Assistance/Ticket', ss, {'request_id': str(uuid.uuid4())}), 200)
show('request_id inválido', rq('POST', 'GappEssentials/Assistance/Ticket', ss, {'request_id': 'x', 'content': 'a'}), 200)
show('categoría que no existe', rq('POST', 'GappEssentials/Assistance/Ticket', ss, {'request_id': str(uuid.uuid4()), 'content': 'a', 'category': 9999}), 200)
show('entidad ajena', rq('POST', 'GappEssentials/Assistance/Ticket', ss, {'request_id': str(uuid.uuid4()), 'content': 'a', 'entity': 77}), 200)
show('assigned_groups sin ASSIGN', rq('POST', 'GappEssentials/Assistance/Ticket', ss, {'request_id': str(uuid.uuid4()), 'content': 'a', 'assigned_groups': [1]}), 200)
# multipart con foto
png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
bd = 'x' + uuid.uuid4().hex
meta = json.dumps({'request_id': str(uuid.uuid4()), 'content': '<p>con foto</p>', 'type': 2})
raw = (f'--{bd}\r\nContent-Disposition: form-data; name="ticket"\r\n\r\n{meta}\r\n--{bd}\r\nContent-Disposition: form-data; name="file[]"; filename="foto.png"\r\nContent-Type: image/png\r\n\r\n').encode() + png + f'\r\n--{bd}--\r\n'.encode()
m = rq('POST', 'GappEssentials/Assistance/Ticket', ss, raw=raw, ctype=f'multipart/form-data; boundary={bd}'); show('E4 multipart con foto', m)
