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
        if self.path.startswith('/echo/'):
            return self.echo_request()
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

    def echo_request(self):
        length = self.headers.get('Content-Length')
        body = self.rfile.read(int(length or 0)).decode('utf-8')
        self.send_response(411 if self.command == 'POST' and length is None else 200)
        self.send_header('Content-Type', 'application/json')
        self.end_headers()
        self.wfile.write(json.dumps({
            'method': self.command, 'length': length, 'body': body,
            'content_type': self.headers.get('Content-Type'),
            'transfer_encoding': self.headers.get('Transfer-Encoding'),
        }).encode())

    do_POST = echo_request
    do_PATCH = echo_request
    do_DELETE = echo_request

server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
print(server.server_port, flush=True)
server.serve_forever()
