"""Local Graph transport fixture: no credentials or external requests."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import threading
import time

lock = threading.Lock()
active = peak = 0

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_GET(self):
        global active, peak
        with lock:
            active += 1
            peak = max(peak, active)
        try:
            if self.path.startswith('/image/'):
                time.sleep(0.05)
            self.send_response(429 if self.path.startswith('/throttled/') else 200)
            self.send_header('Content-Type', 'application/json')
            if self.path.startswith('/throttled/'):
                self.send_header('Retry-After', self.path.rsplit('/', 1)[1])
            self.end_headers()
            self.wfile.write(json.dumps({'path': self.path, 'peak': peak}).encode())
        finally:
            with lock:
                active -= 1

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
print(server.server_port, flush=True)
server.serve_forever()
