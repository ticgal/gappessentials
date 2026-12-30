"""Mide lo nativo para E10-E14 antes de escribirlas (GLPI 12.0.3, seed2)."""
import json
from hl import *
S2 = json.load(open('seed2.json'))
ss = token('ss1', 'ss1'); tech = token('tech1', 'tech1'); adm = token('glpi', 'glpi')
t1, t2, t3, t4 = S2['t1'], S2['t2'], S2['t3'], S2['t4']
r = rq('GET', f'Assistance/Ticket/{t4}', ss); show('ficha t4 (cerrado) satisfaction', (r[0], r[1].get('satisfaction', 'SIN CLAVE') if isinstance(r[1], dict) else r[1]))
show('PATCH satisfaction nativo', rq('PATCH', f'Assistance/Ticket/{t4}', ss, {'satisfaction': {'rating': 4, 'comment': 'bien'}}))
show('PATCH satisfaction_rating', rq('PATCH', f'Assistance/Ticket/{t4}', ss, {'satisfaction_rating': 4}))
show('Timeline/Validation t3 (ss1)', rq('GET', f'Assistance/Ticket/{t3}/Timeline/Validation', ss))
show('PATCH validación nativa (ss1)', rq('PATCH', f'Assistance/Ticket/{t3}/Timeline/Validation/{S2["val3"]}', ss, {'status': 3, 'approval_comment': 'ok'}))
show('Timeline/Solution t2 (ss1)', rq('GET', f'Assistance/Ticket/{t2}/Timeline/Solution', ss))
show('PATCH solución nativa (ss1)', rq('PATCH', f'Assistance/Ticket/{t2}/Timeline/Solution/{S2["sol2"]}', ss, {'status': 3}))
show('POST seguimiento "aprobar" nativo', rq('POST', f'Assistance/Ticket/{t2}/Timeline/Followup', ss, {'content': 'ok', 'add_close': 1}))
show('TeamMember observador (ss1 en t1)', rq('POST', f'Assistance/Ticket/{t1}/TeamMember', ss, {'type': 'User', 'id': S2['ss2'], 'role': 'observer'}))
show('TeamMember GET t1 (ss1)', rq('GET', f'Assistance/Ticket/{t1}/TeamMember', ss), 600)
show('PendingReason del ticket (tech)', rq('GET', f'Assistance/Ticket/{t1}/PendingReason', tech))
show('PendingReason lista (tech)', rq('GET', 'Assistance/PendingReason', tech))
show('Seguimiento con pending_reason (tech)', rq('POST', f'Assistance/Ticket/{t1}/Timeline/Followup', tech, {'content': 'espero', 'pending_reason': 1}))
show('Tarea nativa para tech (estado ticket)', (lambda x: (x[0], x[1].get('status')))(rq('GET', f'Assistance/Ticket/{t1}', tech)))
show('TeamMember tech assign sí mismo', rq('POST', f'Assistance/Ticket/{S2["t3"]}/TeamMember', tech, {'type': 'User', 'id': S2['tech1'], 'role': 'assigned'}))
show('Item/Documents ticket (ss1)', rq('GET', f'Assistance/Ticket/{t1}/Timeline/Document', ss))
show('Timeline completo (ss1)', rq('GET', f'Assistance/Ticket/{t1}/Timeline', ss), 700)
