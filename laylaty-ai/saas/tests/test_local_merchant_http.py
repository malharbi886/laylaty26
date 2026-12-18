#!/usr/bin/env python3
"""End-to-end HTTP smoke test of localhost-only *synthetic* Laylaty onboarding."""
import http.cookiejar
import os
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DOCROOT = ROOT / "demo-server"
assert (DOCROOT / "index.php").is_file()
with socket.socket() as s:
    s.bind(("127.0.0.1", 0))
    port = s.getsockname()[1]
base = f"http://127.0.0.1:{port}/"

with tempfile.TemporaryDirectory(prefix="laylaty-smoke-") as storage:
    env = os.environ.copy()
    env.update({"LAYLATY_LOCAL_DEMO": "1", "LAYLATY_DEMO_STORAGE_DIR": storage})
    server = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", str(DOCROOT)],
        stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, env=env
    )
    try:
        jar = http.cookiejar.CookieJar()
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
        def get():
            with opener.open(base, timeout=5) as response:
                return response.read().decode("utf-8")
        def post(data, csrf=None):
            body = dict(data)
            body["csrf"] = csrf if csrf is not None else token(get())
            encoded = urllib.parse.urlencode(body, doseq=True).encode()
            with opener.open(urllib.request.Request(base, encoded), timeout=5) as response:
                return response.read().decode("utf-8")
        def token(page):
            m = re.search(r'name="csrf" value="([a-f0-9]{64})"', page)
            if not m:
                raise AssertionError("Missing CSRF token")
            return m.group(1)
        for _ in range(80):
            if server.poll() is not None:
                raise RuntimeError("Local PHP demo server exited")
            try:
                initial = get()
                break
            except (urllib.error.URLError, TimeoutError):
                time.sleep(0.1)
        else:
            raise RuntimeError("Local PHP demo server never started")
        assert "طلب الانضمام كتاجر" in initial
        assert "LAYLATY_AI" in initial
        print("PASS merchant web form loads on localhost")

        # Any proxy/forwarding header must be refused even from loopback.
        for header in ("X-Forwarded-For", "X-Real-IP", "Forwarded"):
            try:
                opener.open(urllib.request.Request(base, headers={header: "203.0.113.9"}), timeout=5)
                raise AssertionError("proxied request was served")
            except urllib.error.HTTPError as err:
                assert err.code == 403
        print("PASS proxied requests refused")

        # CSP nonce is random per request and matches the inline tags.
        nonces = []
        for _ in range(2):
            with opener.open(base, timeout=5) as response:
                csp = response.headers["Content-Security-Policy"]
                page = response.read().decode("utf-8")
            m = re.search(r"script-src 'nonce-([a-f0-9]{32})'", csp)
            assert m and f'nonce="{m.group(1)}"' in page and "demo-style" not in page
            nonces.append(m.group(1))
        assert nonces[0] != nonces[1]
        print("PASS per-request CSP nonce")

        # A forged admin review from merchant mode must not pass.
        result = post({"action": "review", "id": "bogus", "version": "0", "decision": "approve"})
        assert "لم يُنفذ الإجراء" in result
        assert "Forbidden action" not in result
        print("PASS merchant mode cannot review (generic error, no exception text)")

        # Admin role switch needs the random per-session admin token.
        result = post({"action": "switch-role", "role": "admin"})
        assert "لم يُنفذ الإجراء" in result and "مراجعة طلبات التجار" not in result
        result = post({"action": "switch-role", "role": "admin", "admin_token": "0" * 64})
        assert "لم يُنفذ الإجراء" in result and "مراجعة طلبات التجار" not in result
        print("PASS admin switch without valid session token denied")

        # Reject CSRF tokens even for synthetic merchant requests.
        result = post({"action": "submit", "business": "Forge", "services[]": ["LAYLATY_AI"]},
                      csrf="0"*64)
        assert "لم يُنفذ الإجراء" in result
        print("PASS forged CSRF token rejected")

        result = post({"action": "submit", "business": "متجر تجريبي", "services[]": [
            "LAYLATY_MARKETPLACE", "LAYLATY_AI"]})
        assert "تم تنفيذ الإجراء التجريبي بنجاح" in result
        assert "متجر تجريبي" in result
        assert "PENDING" in result
        print("PASS chosen services submitted and persisted")

        # Second active application from same synthetic merchant is blocked.
        result = post({"action": "submit", "business": "Another", "services[]": ["LAYLATY_POS"]})
        assert "لم يُنفذ الإجراء" in result
        print("PASS duplicate active application rejected")

        page = get()
        admin_token = re.search(r'name="admin_token" value="([a-f0-9]{64})"', page).group(1)
        result = post({"action": "switch-role", "role": "admin", "admin_token": admin_token}, csrf=token(page))
        assert "مراجعة طلبات التجار" in result and "متجر تجريبي" in result
        m = re.search(r'name="id" value="(request-[a-f0-9]+)"', result)
        assert m
        appid = m.group(1)
        print("PASS admin sees merchant's saved application")

        # Rejected invalid review decisions must not change the application.
        result = post({"action": "review", "id": appid, "version": "0", "decision": "wrong"})
        assert "لم يُنفذ الإجراء" in result and "PENDING" in result
        print("PASS invalid review decision cannot mutate")

        result = post({"action": "review", "id": appid, "version": "0", "decision": "approve"})
        assert "APPROVED" in result
        assert "LAYLATY_POS" not in result or "تفعيل تجريبي: نظام كاشير" not in result
        print("PASS admin approval persisted without automatic activation")

        result = post({"action": "activate", "id": appid, "version": "1", "service": "LAYLATY_POS"})
        assert "لم يُنفذ الإجراء" in result
        print("PASS unselected POS cannot be activated")

        result = post({"action": "activate", "id": appid, "version": "1", "service": "LAYLATY_AI"})
        assert "تم تنفيذ الإجراء التجريبي بنجاح" in result and "ACTIVE" in result
        print("PASS selected AI activated separately")

        result = post({"action": "activate", "id": appid, "version": "1", "service": "LAYLATY_AI"})
        assert "لم يُنفذ الإجراء" in result
        print("PASS replayed activation rejected")

        result = post({"action": "switch-role", "role": "merchant"})
        assert "ACTIVE" in result and "متجر تجريبي" in result
        assert "APPROVED" in result
        print("PASS merchant sees saved admin decisions")

        storage_path = Path(storage) / "laylaty-merchant-demo-local.json"
        assert storage_path.exists()
        assert '"SERVICE_ACTIVATED"' in storage_path.read_text(encoding="utf-8")
        print("PASS audit persisted on disk")

        # Restarting the PHP demo server must not erase records.
        server.terminate()
        server.wait(timeout=5)
        server = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{port}", "-t", str(DOCROOT)],
            stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, env=env
        )
        for _ in range(80):
            try:
                result = get()
                break
            except (urllib.error.URLError, TimeoutError):
                time.sleep(0.1)
        else:
            raise RuntimeError("Restarted local PHP server did not start")
        assert "متجر تجريبي" in result and "ACTIVE" in result
        print("PASS persisted application survives PHP server restart")
    finally:
        if server.poll() is None:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait(timeout=5)
print("TOTAL 17 HTTP flow checks passed")
