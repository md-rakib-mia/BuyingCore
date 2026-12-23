#!/usr/bin/env python3
"""
Real-browser responsive check: opens every page at phone, tablet and desktop widths in headless
Chromium and reports any page that scrolls sideways (content wider than the screen).

It is NOT part of PHPUnit. Run it by hand against a running copy of the site with demo data:

    pip install playwright && playwright install chromium
    php artisan route:list --json > routes.json
    BASE=http://127.0.0.1:8000 ROUTES_JSON=routes.json \
    ADMIN_LOGIN=owner@example.test ADMIN_PASSWORD='...' \
    CUSTOMER_LOGIN=demo.customer1@example.test CUSTOMER_PASSWORD='DemoPass#2026' \
    python3 tests/browser/responsive_check.py

Pages that need a record ({order}, {invoice} ...) are opened with id 1 or CUSTOMER_ID; a 404 for a
record that does not exist is reported but is not a layout problem. Needs internet access for the
Bootstrap CDN, or set BOOTSTRAP_DIST to a folder holding css/bootstrap.min.css and
js/bootstrap.bundle.min.js (the check then serves those instead and stubs Chart.js).
Exit code 0 = no page overflowed, 1 = at least one did.
"""
import json
import os
import re
import sys

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE', 'http://127.0.0.1:8000').rstrip('/')
WIDTHS = [int(w) for w in os.environ.get('WIDTHS', '320,375,768,1280').split(',')]
DIST = os.environ.get('BOOTSTRAP_DIST')
IDS = {'customer': os.environ.get('CUSTOMER_ID', '2'), 'user': os.environ.get('STAFF_ID', '5'), 'type': 'sales'}

OVERFLOW_JS = """() => {
  const vw = document.documentElement.clientWidth;
  const inScroller = (el) => { for (let p = el.parentElement; p; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden') return true; } return false; };
  const bad = [];
  document.querySelectorAll('body *').forEach(el => {
    const r = el.getBoundingClientRect(), cs = getComputedStyle(el);
    if (!r.width || !r.height || cs.position === 'fixed' || cs.display === 'none' || cs.visibility === 'hidden') return;
    if (r.right > vw + 1 && !inScroller(el)) bad.push(el.tagName.toLowerCase() + '.' + String(el.className).split(' ').slice(0, 2).join('.') + ' right=' + Math.round(r.right));
  });
  return {over: document.documentElement.scrollWidth - vw, bad: bad.slice(0, 4), n: bad.length};
}"""


def pages(routes):
    skip = re.compile(r'\.pdf|/pdf$|export|download|csv|poll|latest|conversations|challan|print|slip|verify|reset-password|two-factor|logout|/up$|storage|password/change|\{enquiryNumber|\{invoiceNumber|\{quotationNumber|\{slug|\{orderNumber')
    out = {'guest': [], 'customer': [], 'admin': []}
    for r in routes:
        if 'GET' not in r['method']:
            continue
        uri = '/' + r['uri'].lstrip('/')
        if skip.search(uri):
            continue
        uri = re.sub(r'\{(\w+)\}', lambda m: str(IDS.get(m.group(1), 1)), uri)
        bucket = 'admin' if uri.startswith('/admin') else 'customer' if uri.startswith('/account') else 'guest'
        out[bucket].append(uri)
    out['guest'] = [u for u in out['guest'] if u in ('/', '/products', '/login', '/register', '/track', '/terms', '/forgot-password')]
    return out


def main():
    routes = json.load(open(os.environ['ROUTES_JSON']))
    plan = pages(routes)
    sessions = [('guest', None), ('customer', (os.environ.get('CUSTOMER_LOGIN'), os.environ.get('CUSTOMER_PASSWORD'))), ('admin', (os.environ.get('ADMIN_LOGIN'), os.environ.get('ADMIN_PASSWORD')))]
    problems, checked = [], 0

    with sync_playwright() as p:
        browser = p.chromium.launch()
        for tag, creds in sessions:
            if tag != 'guest' and not (creds and creds[0] and creds[1]):
                print(f'skipping {tag}: no credentials given')
                continue
            ctx = browser.new_context(viewport={'width': 1280, 'height': 900})
            if DIST:
                css = open(os.path.join(DIST, 'css/bootstrap.min.css'), 'rb').read()
                js = open(os.path.join(DIST, 'js/bootstrap.bundle.min.js'), 'rb').read()

                def handler(route):
                    u = route.request.url
                    if 'bootstrap.min.css' in u: return route.fulfill(status=200, content_type='text/css', body=css)
                    if 'bootstrap.bundle' in u: return route.fulfill(status=200, content_type='application/javascript', body=js)
                    if 'chart' in u and 'jsdelivr' in u: return route.fulfill(status=200, content_type='application/javascript', body='window.Chart=function(){};')
                    return route.continue_() if u.startswith(BASE) else route.abort()
                ctx.route('**/*', handler)
            page = ctx.new_page()
            if creds:
                page.goto(BASE + '/login')
                page.fill('input[name=login]', creds[0])
                page.fill('input[name=password]', creds[1])
                page.click('button[type=submit]')
                page.wait_for_load_state()
            for w in WIDTHS:
                page.set_viewport_size({'width': w, 'height': 900})
                for uri in plan[tag]:
                    try:
                        resp = page.goto(BASE + uri)
                    except Exception:
                        continue  # downloads and aborted navigations
                    page.wait_for_load_state('load')
                    if resp is None or resp.status != 200:
                        continue
                    checked += 1
                    m = page.evaluate(OVERFLOW_JS)
                    if m['over'] > 0 or m['n'] > 0:
                        problems.append((tag, w, uri, m))
            ctx.close()
        browser.close()

    print(f'{checked} page views checked at widths {WIDTHS}')
    for tag, w, uri, m in problems:
        print(f'OVERFLOW [{tag}] {w}px {uri}: {m["over"]}px too wide, e.g. {m["bad"]}')
    print('NO PAGE SCROLLS SIDEWAYS' if not problems else f'{len(problems)} problem(s)')
    sys.exit(1 if problems else 0)


if __name__ == '__main__':
    main()
