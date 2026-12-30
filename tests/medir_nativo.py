import json, uuid
from hl import *
ss = token('ss1', 'ss1'); ss2 = token('ss2', 'ss2'); tech = token('tech1', 'tech1'); adm = token('glpi', 'glpi')
show('session (ss1)', rq('GET', 'session', ss), 200)
show('Session/EntityTree', rq('GET', 'Session/EntityTree', ss))
show('Dropdowns/ITILCategory (ss1)', rq('GET', 'Dropdowns/ITILCategory?limit=5', ss))
show('Dropdowns/Location (ss1)', rq('GET', 'Dropdowns/Location?limit=5', ss))
s, c, _ = rq('POST', 'Dropdowns/ITILCategory', adm, {'name': 'Impresoras ' + uuid.uuid4().hex[:4], 'is_helpdeskvisible': True, 'is_incident': True, 'is_request': True}); show('crear categoría (admin)', (s, c))
show('ITILCategory ahora (ss1)', rq('GET', 'Dropdowns/ITILCategory?limit=5', ss))
cat = c.get('id') if isinstance(c, dict) else None
s, t, _ = rq('POST', 'Assistance/Ticket', ss, {'name': 'nativo ss1', 'content': '<p>hola</p>', 'type': 1, 'category': cat}); show('crear ticket nativo (ss1)', (s, t)); tid = t.get('id') if isinstance(t, dict) else None
if tid:
    show('ticket (ss1) team', (lambda x: (x[0], {k: x[1].get(k) for k in ('id', 'name', 'team', 'category', 'status')}))(rq('GET', f'Assistance/Ticket/{tid}', ss)), 500)
    show('ticket ajeno (ss2)', rq('GET', f'Assistance/Ticket/{tid}', ss2))
    show('lista (ss1)', (lambda x: (x[0], len(x[1]) if isinstance(x[1], list) else x[1]))(rq('GET', 'Assistance/Ticket?limit=10', ss)))
    show('lista (ss2)', (lambda x: (x[0], len(x[1]) if isinstance(x[1], list) else x[1]))(rq('GET', 'Assistance/Ticket?limit=10', ss2)))
    show('seguimiento (ss1)', rq('POST', f'Assistance/Ticket/{tid}/Timeline/Followup', ss, {'content': 'otro'}))
    show('timeline (ss1)', (lambda x: (x[0], [i.get('type') for i in x[1]] if isinstance(x[1], list) else x[1]))(rq('GET', f'Assistance/Ticket/{tid}/Timeline', ss)))
    show('timeline Document (ss1)', rq('GET', f'Assistance/Ticket/{tid}/Timeline/Document', ss))
    show('solución (tech)', rq('POST', f'Assistance/Ticket/{tid}/Timeline/Solution', adm, {'content': 'listo'}), 200)
    s, tl, _ = rq('GET', f'Assistance/Ticket/{tid}/Timeline/Solution', ss); show('Timeline/Solution (ss1)', (s, tl), 300)
    sid = tl[0]['item']['id'] if isinstance(tl, list) and tl else None
    if sid:
        show('PATCH solución aprobar (ss1)', rq('PATCH', f'Assistance/Ticket/{tid}/Timeline/Solution/{sid}', ss, {'status': 3}), 300)
    show('ticket status (ss1)', (lambda x: (x[0], x[1].get('status')))(rq('GET', f'Assistance/Ticket/{tid}', ss)))
    show('equipo: filtro team', rq('GET', 'Assistance/Ticket?filter=' + 'team.id==7&limit=3', ss), 200)
show('GraphQL (ss1, scope api)', rq('POST', 'GraphQL/', ss, raw=b'{"query":"{ TicketSatisfaction { id } }"}', ctype='application/json'), 200)
show('Administration/User (ss1)', rq('GET', 'Administration/User?limit=3', ss), 200)
