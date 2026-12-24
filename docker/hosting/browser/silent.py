"""Accepts connections on the ports of Telegram and SMTP and never answers."""
import socket
import threading


def serve(port):
    server = socket.create_server(('', port), backlog=100)
    connections = []
    while True:
        connections.append(server.accept())


for port in (443, 25, 465, 587):
    threading.Thread(target=serve, args=(port,)).start()
