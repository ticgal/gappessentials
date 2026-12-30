import json, subprocess, uuid
from hl import *
ss = token('ss1', 'ss1'); ss2 = token('ss2', 'ss2'); adm = token('glpi', 'glpi')
def total(x): return (x[0], len(x[1]) if isinstance(x[1], list) else x[1])
s, t, _ = rq('POST', 'Assistance/Ticket', adm, {'name': 'escenario', 'content': '<p>x</p>', 'type': 1, 'entity': 0}); tid = t['id']
show('TeamMember requester=ss1 (admin)', rq('POST', f'Assistance/Ticket/{tid}/TeamMember', adm, {'type': 'User', 'id': 7, 'role': 'requester'}))
show('ticket team (ss1)', (lambda x: (x[0], x[1].get('team')))(rq('GET', f'Assistance/Ticket/{tid}', ss)), 300)
show('lista ss1', total(rq('GET', 'Assistance/Ticket?limit=50', ss)))
show('lista ss2', total(rq('GET', 'Assistance/Ticket?limit=50', ss2)))
# solución y aprobación
show('solución (admin)', rq('POST', f'Assistance/Ticket/{tid}/Timeline/Solution', adm, {'content': 'hecho'}), 120)
tl = rq('GET', f'Assistance/Ticket/{tid}/Timeline/Solution', ss)[1]; sid = tl[0]['item']['id']
show('PATCH solución status=3 (requester ss1)', rq('PATCH', f'Assistance/Ticket/{tid}/Timeline/Solution/{sid}', ss, {'status': 3}), 200)
show('ticket status', (lambda x: (x[0], x[1].get('status')))(rq('GET', f'Assistance/Ticket/{tid}', ss)))
# validación
s, t2, _ = rq('POST', 'Assistance/Ticket', adm, {'name': 'validacion', 'content': '<p>v</p>', 'type': 1, 'entity': 0}); t2id = t2['id']
rq('POST', f'Assistance/Ticket/{t2id}/TeamMember', adm, {'type': 'User', 'id': 7, 'role': 'requester'})
show('validación pedida a ss1 (admin)', rq('POST', f'Assistance/Ticket/{t2id}/Timeline/Validation', adm, {'requested_approver_type': 'User', 'requested_approver_id': 7, 'submission_comment': 'ok?'}), 200)
v = rq('GET', f'Assistance/Ticket/{t2id}/Timeline/Validation', ss); show('validaciones (ss1)', v, 250)
vid = v[1][0]['item']['id'] if isinstance(v[1], list) and v[1] else None
if vid: show('PATCH validación aprobar (ss1)', rq('PATCH', f'Assistance/Ticket/{t2id}/Timeline/Validation/{vid}', ss, {'status': 3, 'comment_validation': 'sí'}), 250)
# documentos
out = subprocess.run(['podman', 'exec', '-i', 'gappessentials4-test_glpi_1', 'sh', '-c', f'cat > /tmp/sd.php; cd /var/www/glpi && php /tmp/sd.php {tid}; rm /tmp/sd.php'], input=open('seed_doc.php', 'rb').read(), capture_output=True, timeout=120)
print('seed doc:', out.stdout.decode().strip()[-120:], out.stderr.decode().strip()[-200:])
show('Timeline/Document (ss1)', rq('GET', f'Assistance/Ticket/{tid}/Timeline/Document', ss), 300)
show('Timeline completo (ss1) tipos', (lambda x: (x[0], [i.get('type') for i in x[1]] if isinstance(x[1], list) else x[1]))(rq('GET', f'Assistance/Ticket/{tid}/Timeline', ss)), 300)
show('Management/Document list (ss1)', rq('GET', 'Management/Document?limit=5', ss), 150)
docs = rq('GET', f'Management/Document?limit=5', adm)[1]
did = docs[0]['id'] if isinstance(docs, list) and docs else None
if did:
    show('Download (ss1, doc propio)', rq('GET', f'Management/Document/{did}/Download', ss), 150)
    show('Download (admin)', rq('GET', f'Management/Document/{did}/Download', adm), 150)
show('filtro requester natural', rq('GET', 'Assistance/Ticket?filter=' + 'team.type==requester&limit=3', ss), 200)
