"""Small HTTP supervisor; model memory belongs to a short-lived child process."""
import json
import os
from pathlib import Path
import subprocess
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

MAX_CONTEXT = int(os.getenv('CHRONOS_MAX_CONTEXT', '512'))
MAX_HORIZON = int(os.getenv('CHRONOS_MAX_HORIZON', '64'))
TIMEOUT = int(os.getenv('CHRONOS_TIMEOUT', '120'))
SLOT = threading.Lock()


class Handler(BaseHTTPRequestHandler):
    def setup(self):
        super().setup()
        self.connection.settimeout(10)

    def reply(self, status, data):
        body = json.dumps(data, allow_nan=False).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path != '/health':
            return self.reply(404, {'error': 'Not found'})
        ready = any(Path(os.getenv('CHRONOS_MODEL_PATH', '/opt/chronos-model')).glob('*.safetensors'))
        self.reply(200 if ready else 503, {'status': 'ok' if ready else 'missing_weights',
                   'busy': SLOT.locked(), 'model': 'chronos-2-small',
                   'max_context': MAX_CONTEXT, 'max_horizon': MAX_HORIZON,
                   'unload_after_request': True})

    def do_POST(self):
        if self.path != '/forecast':
            return self.reply(404, {'error': 'Not found'})
        try:
            size = int(self.headers.get('Content-Length', '0'))
            if self.headers.get('Transfer-Encoding') or not 0 < size <= 65536:
                return self.reply(413, {'error': 'Body must be 1..65536 bytes; Content-Length required'})
            data = json.loads(self.rfile.read(size))
            from forecast import validate
            validate(data, MAX_CONTEXT, MAX_HORIZON)
        except (ValueError, TypeError, OverflowError) as exc:
            return self.reply(400, {'error': str(exc)})
        if not SLOT.acquire(blocking=False):
            return self.reply(429, {'error': 'Inference busy; retry later'})
        try:
            result = subprocess.run([sys.executable, '/app/forecast.py'],
                                    input=json.dumps(data), text=True, capture_output=True,
                                    timeout=TIMEOUT)
            if result.returncode:
                print(result.stderr, file=sys.stderr)
                return self.reply(500, {'error': 'Inference failed; see server logs'})
            self.reply(200, json.loads(result.stdout))
        except subprocess.TimeoutExpired:
            self.reply(504, {'error': 'Inference timeout; worker terminated'})
        finally:
            SLOT.release()


if __name__ == '__main__':
    if not 2 <= MAX_CONTEXT <= 8192 or not 1 <= MAX_HORIZON <= 256 or TIMEOUT < 1:
        raise ValueError('Invalid API limits')
    ThreadingHTTPServer(('0.0.0.0', 8000), Handler).serve_forever()
