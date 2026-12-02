"""Pruebas HTTP contra el servidor local con OpenRouter simulado."""
import json
import os
import re
from http.cookiejar import CookieJar
from urllib.error import HTTPError
from urllib.request import Request, build_opener, HTTPCookieProcessor

base = os.getenv('TEST_APP_URL', 'http://127.0.0.1:8766').rstrip('/')
client = build_opener(HTTPCookieProcessor(CookieJar()))
with client.open(base + '/') as response:
    token = re.search(r'data-csrf="([a-f0-9]+)"', response.read().decode()).group(1)
    assert response.headers['X-Frame-Options'] == 'DENY'


def request(action, data=None, expected=200, csrf=True, raw=None, content_type='application/json'):
    headers = {'Content-Type': content_type}
    if csrf:
        headers['X-CSRF-Token'] = token
    body = raw if raw is not None else (json.dumps(data).encode() if data is not None else None)
    req = Request(base + '/api.php?action=' + action, data=body, headers=headers)
    try:
        response = client.open(req, timeout=30)
    except HTTPError as error:
        response = error
    with response:
        payload = response.read()
        assert response.status == expected, (action, response.status, payload[:300])
        if 'application/json' in response.headers.get('Content-Type', ''):
            result = json.loads(payload)
            assert result['ok'] == (expected == 200), result
            return result
        return payload


assert request('status')['data']['status'] == 'idle'
request('start', {}, expected=419, csrf=False)
request('start', {'name': []}, expected=422)
request('start', {'role': []}, expected=422)
request('start', {'role': 'inexistente'}, expected=422)
request('start', raw=b'[]', expected=400)
request('start', raw=b'{}' + b' ' * 20000, expected=413)
request('start', {}, expected=415, content_type='application/json-other')
state = request('start', {'name': 'Participante', 'role': 'programador'})['data']
assert state['role'] == 'programador'
first_id = state['question']['id']
request('answer', {'answer': 'Ejemplo'}, expected=422)
request('answer', {'answer': 'Ejemplo', 'id': first_id, 'method': []}, expected=422)
request('speech', {'id': []}, expected=409)
assert request('speech', {'id': first_id}).startswith(b'ID3-ES')
boundary = 'local-audio-test'
form = (f'--{boundary}\r\nContent-Disposition: form-data; name="format"\r\n\r\nwebm\r\n'
        f'--{boundary}\r\nContent-Disposition: form-data; name="audio"; filename="audio.webm"\r\n'
        'Content-Type: audio/webm\r\n\r\n').encode() + b'0' * 200 + f'\r\n--{boundary}--\r\n'.encode()
assert request('transcribe', raw=form, content_type=f'multipart/form-data; boundary={boundary}')['text']
state = request('answer', {'answer': 'Describí un procedimiento concreto.', 'id': first_id})['data']
request('answer', {'answer': 'Respuesta repetida', 'id': first_id}, expected=409)
for _ in range(7):
    state = request('answer', {'answer': 'Describí un procedimiento concreto.', 'id': state['question']['id']})['data']
assert state['question']['stage'] == 'offer'
state = request('answer', {'answer': 'No', 'id': state['question']['id']})['data']
assert state['status'] == 'finished'
assert request('evaluate', {})['data']['english']['status'] == 'no_evaluado'
assert request('report', {}).startswith(b'%PDF-1.4')
assert request('reset', {})['data']['status'] == 'idle'
assert request('status')['data']['status'] == 'idle'
print('API HTTP: sesión, CSRF, validación, respuestas duplicadas, voz y transcripción, evaluación, PDF y reinicio correctos.')
