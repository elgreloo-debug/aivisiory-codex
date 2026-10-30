#!/usr/bin/env python3
"""Real Chromium/WebDriver smoke against the disposable Apache app, no external APIs."""
import json
import os
import pathlib
import time
from urllib.parse import urlparse

from selenium import webdriver
from selenium.webdriver.chrome.options import Options

base = os.getenv("AIVISIORY_BROWSER_BASE_URL", "http://web/aivisiory").rstrip("/")
remote = os.getenv("AIVISIORY_SELENIUM_URL", "http://selenium:4444")
report_path = pathlib.Path(os.getenv("AIVISIORY_BROWSER_REPORT", "verification/v460/browser_apache_smoke_v460.json"))
report_path.parent.mkdir(parents=True, exist_ok=True)
checks = []
driver = None

def record(name, ok, details=None):
    checks.append({"name": name, "status": "PASS" if ok else "FAIL", "details": details or {}})
    if not ok:
        raise AssertionError(name)

def make_driver():
    opts = Options()
    opts.add_argument("--headless=new")
    opts.add_argument("--no-sandbox")
    opts.add_argument("--disable-dev-shm-usage")
    # This browser lives on an internal-only network, with no Internet route.
    opts.add_argument("--proxy-server=direct://")
    opts.set_capability("goog:loggingPrefs", {"browser": "ALL"})
    last = None
    for _ in range(30):
        try:
            return webdriver.Remote(command_executor=remote, options=opts)
        except Exception as exc:
            last = exc
            time.sleep(2)
    raise RuntimeError(f"Selenium WebDriver unavailable: {type(last).__name__}")

try:
    driver = make_driver()
    for width in (390, 768, 1280):
        driver.set_window_size(width, 900)
        for locale, route in (("en", "en/"), ("ru", "ru/"), ("ua", "ua/"), ("en_features", "en/features")):
            driver.get(f"{base}/{route}")
            body = driver.find_element("tag name", "body").text
            title = driver.title
            overflow = driver.execute_script("return document.documentElement.scrollWidth > window.innerWidth")
            record(f"{locale}_public_page_{width}px", "AIVisiory" in body and bool(title), {"title": title, "horizontal_overflow": overflow, "url": driver.current_url})
            record(f"{locale}_public_page_no_horizontal_overflow_{width}px", not overflow, {"width": width})

    driver.set_window_size(1280, 900)
    driver.get(f"{base}/register")
    record("registration_form_renders", bool(driver.find_elements("css selector", "form input[type=email]")), {"url": driver.current_url})
    driver.get(f"{base}/dashboard")
    path = urlparse(driver.current_url).path
    record("private_dashboard_redirects_guest_to_login", path.endswith("/login"), {"url": driver.current_url})
    driver.get("http://phpmyadmin/")
    pma_body = driver.find_element("tag name", "body").text
    record("phpmyadmin_connects_to_disposable_mysql", "phpMyAdmin" in driver.title and "aivisiory_integration_test" in pma_body, {"title": driver.title, "database_visible": "aivisiory_integration_test" in pma_body})
    severe = [entry for entry in driver.get_log("browser") if entry.get("level") == "SEVERE"]
    record("no_severe_browser_console_errors", not severe, {"count": len(severe), "entries": severe})
except Exception as exc:
    if not checks or checks[-1]["status"] != "FAIL":
        checks.append({"name": "browser_smoke_execution", "status": "FAIL", "details": {"error": type(exc).__name__}})
finally:
    if driver is not None:
        driver.quit()
    report_path.write_text(json.dumps({"scope": "Actual Chromium via Selenium against disposable MySQL-backed Apache app; no live APIs", "checks": checks, "passed": sum(item["status"] == "PASS" for item in checks), "failed": sum(item["status"] == "FAIL" for item in checks)}, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

print(json.dumps({"report": str(report_path), "passed": sum(item["status"] == "PASS" for item in checks), "failed": sum(item["status"] == "FAIL" for item in checks)}, ensure_ascii=False))
raise SystemExit(1 if any(item["status"] == "FAIL" for item in checks) else 0)
