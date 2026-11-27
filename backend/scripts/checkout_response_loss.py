"""Local one-shot transport fault: commit upstream, drop downstream HTTP response."""
import http.client
from http.server import BaseHTTPRequestHandler, HTTPServer
from threading import Thread


def discard_response(upstream):
    """Return observed upstream result only to the test harness, never to the client."""
    results, failures = [], []

    class DropHandler(BaseHTTPRequestHandler):
        def do_POST(self):
            try:
                if self.path != '/submit':
                    raise ValueError('unexpected path')
                results.append(upstream())
            except Exception as exc:
                failures.append(exc)
            finally:
                # Return without writing a status line, after upstream completes.
                self.close_connection = True

        def log_message(self, *args):
            pass

    with HTTPServer(('127.0.0.1', 0), DropHandler) as server:
        server.timeout = 5
        thread = Thread(target=server.handle_request, daemon=True)
        thread.start()
        client = http.client.HTTPConnection('127.0.0.1', server.server_port, timeout=40)
        dropped = False
        try:
            client.request('POST', '/submit', body=b'')
            try:
                client.getresponse()
            except http.client.RemoteDisconnected:
                dropped = True
        finally:
            client.close()
            thread.join(45)
        if thread.is_alive():
            raise RuntimeError('fault-injection server did not stop')
    if failures:
        raise failures[0]
    if not dropped or len(results) != 1:
        raise AssertionError('client did not experience exactly one lost response')
    return results[0]
