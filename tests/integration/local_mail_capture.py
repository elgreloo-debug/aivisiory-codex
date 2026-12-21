"""In-memory loopback SMTP sink for synthetic account mail only."""
from email import policy
from email.message import EmailMessage
from email.parser import BytesParser
import smtplib
import socketserver
from threading import Thread


class Capture(socketserver.StreamRequestHandler):
    def handle(self):
        self.connection.settimeout(5)
        self.wfile.write(b'220 local.test ESMTP\r\n')
        while line := self.rfile.readline(2048):
            command = line.split(None, 1)[0].upper()
            if command == b'QUIT':
                self.wfile.write(b'221 bye\r\n')
                return
            if command == b'DATA':
                self.wfile.write(b'354 mail input\r\n')
                data = bytearray()
                while len(data) < 65536:
                    line = self.rfile.readline(2048)
                    if not line:
                        return
                    if line == b'.\r\n':
                        break
                    data.extend(line[1:] if line.startswith(b'..') else line)
                else:
                    return
                self.server.received = BytesParser(policy=policy.default).parsebytes(data)
            elif command not in (b'EHLO', b'HELO', b'MAIL', b'RCPT'):
                return
            self.wfile.write(b'250 OK\r\n')


def deliver(message):
    if not message['to'].endswith('@example.invalid'):
        raise ValueError('Synthetic recipient required')
    mail = EmailMessage()
    mail['From'] = 'accounts@example.invalid'
    mail['To'] = message['to']
    mail['Subject'] = message['subject']
    mail.set_content(message['text'], cte='base64')
    with socketserver.TCPServer(('127.0.0.1', 0), Capture) as sink:
        sink.timeout = 5
        thread = Thread(target=sink.handle_request, daemon=True)
        thread.start()
        with smtplib.SMTP(*sink.server_address, local_hostname='client.test', timeout=5) as sender:
            sender.send_message(mail)
        thread.join(6)
        received = sink.received
    if str(received['To']) != message['to'] or str(received['Subject']) != message['subject']:
        raise ValueError('Mail envelope mismatch')
    text = received.get_content().replace('\r\n', '\n').rstrip('\n')
    if text != message['text'].rstrip('\n'):
        raise ValueError('Mail body mismatch')
    return text
