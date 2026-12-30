import json
from hl import *
ss = token('ss1', 'ss1'); ss2 = token('ss2', 'ss2'); tech = token('tech1', 'tech1'); adm = token('glpi', 'glpi')
s, t, _ = rq('POST', 'Assistance/Ticket', adm, {'name': 'actores', 'content': '<p>x</p>', 'type': 1, 'entity': 0}); tid = t['id']
rq('POST', f'Assistance/Ticket/{tid}/TeamMember', adm, {'type': 'User', 'id': 7, 'role': 'requester'})
show('ss1 añade observador ss2 (TeamMember)', rq('POST', f'Assistance/Ticket/{tid}/TeamMember', ss, {'type': 'User', 'id': 8, 'role': 'observer'}), 200)
show('tech lee el ticket', (lambda x: (x[0], x[1].get('id') if isinstance(x[1], dict) else x[1]))(rq('GET', f'Assistance/Ticket/{tid}', tech)))
show('tech se asigna (TeamMember)', rq('POST', f'Assistance/Ticket/{tid}/TeamMember', tech, {'type': 'User', 'id': 9, 'role': 'assigned'}), 200)
show('PendingReason del ticket (admin)', rq('GET', f'Assistance/Ticket/{tid}/PendingReason', adm), 200)
show('PendingReason POST item (admin)', rq('POST', f'Assistance/Ticket/{tid}/PendingReason', adm, {'pending_reason': 1}), 200)
show('PATCH status=4 (admin)', rq('PATCH', f'Assistance/Ticket/{tid}', adm, {'status': 4}), 200)
show('ticket final team', (lambda x: (x[0], [(m['role'], m['name']) for m in x[1].get('team', [])]))(rq('GET', f'Assistance/Ticket/{tid}', adm)), 300)
