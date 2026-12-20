"""Real-browser and HTTP homologation of gouveatech/assets using only public Packagist packages.

Usage: python check.py BASE_URL   (Chrome/Chromium from $GT_CHROME or the usual locations)
Everything is synthetic and runs against a loopback PHP server; no external service is contacted.
"""
import base64, hashlib, json, os, re, shutil, subprocess, sys, tempfile, urllib.error, urllib.parse, urllib.request

BASE = sys.argv[1].rstrip('/')
WIDTHS = [1920, 1440, 1366, 1280, 1024, 768, 390]
failures = []


def check(label, condition, detail=''):
    print(('PASS ' if condition else 'FAIL ') + label + (f' [{detail}]' if detail and not condition else ''))
    if not condition:
        failures.append(label)


def chrome():
    candidates = [os.environ.get('GT_CHROME', ''), shutil.which('google-chrome') or '', shutil.which('chromium') or '',
                  shutil.which('chromium-browser') or '', r'C:\Program Files\Google\Chrome\Application\chrome.exe']
    for candidate in candidates:
        if candidate and os.path.isfile(candidate):
            return candidate
    sys.exit('No Chrome/Chromium binary found.')


CHROME = chrome()


def fetch(path, **kwargs):
    request = urllib.request.Request(BASE + path, headers=kwargs.get('headers', {}))
    try:
        with urllib.request.urlopen(request) as response:
            return response.status, {k.lower(): v for k, v in response.headers.items()}, response.read()
    except urllib.error.HTTPError as error:
        return error.code, {k.lower(): v for k, v in error.headers.items()}, error.read()


def browse(query, scheme):
    profile = tempfile.mkdtemp(prefix='gt-chrome-')
    flags = ['--headless=new', '--disable-gpu', '--no-first-run', '--no-sandbox', '--disable-dev-shm-usage',
             f'--user-data-dir={profile}', '--window-size=2000,1000', f'--blink-settings=preferredColorScheme={scheme}',
             '--virtual-time-budget=8000', '--dump-dom', f'{BASE}/__harness?{query}']
    result = subprocess.run([CHROME] + flags, capture_output=True, text=True, timeout=120)
    shutil.rmtree(profile, ignore_errors=True)
    match = re.search(r'<pre id="out">(.*?)</pre>', result.stdout, re.S)
    if not match:
        return None
    return json.loads(match.group(1).replace('&quot;', '"').replace('&amp;', '&').replace('&lt;', '<').replace('&gt;', '>'))


# ---- HTTP layer: published bytes, SRI, MIME, cache, CSP headers ---------------------------------------
status, _, body = fetch('/__manifest')
records = json.loads(body)
check('manifest served through HTTP + MVC stack', status == 200 and len(records) == 6)
mime = {'stylesheet': 'text/css', 'javascript': 'text/javascript'}
for record in records:
    status, headers, data = fetch('/assets/' + record['path'])
    digest = hashlib.sha256(data).hexdigest()
    check(f"{record['name']}: bytes match SHA-256 and SRI",
          status == 200 and digest == record['sha256'] and record['integrity'] == 'sha256-' + base64.b64encode(hashlib.sha256(data).digest()).decode())
    check(f"{record['name']}: MIME, immutable cache, nosniff",
          headers.get('content-type', '').split(';')[0] == mime[record['type']]
          and 'immutable' in headers.get('cache-control', '') and headers.get('x-content-type-options') == 'nosniff')
check('unknown and traversal asset requests are refused',
      fetch('/assets/' + 'a' * 64 + '.css')[0] == 404 and fetch('/assets/..%2f..%2fcomposer.json')[0] != 200
      and fetch('/assets/%2e%2e/composer.json')[0] != 200)
page_headers = [fetch('/?theme=light')[1] for _ in range(2)]
nonces = [re.search(r"'nonce-([A-Za-z0-9+/=]+)'", h['content-security-policy']).group(1) for h in page_headers]
check('per-response nonce differs and CSP has no unsafe-inline/unsafe-eval',
      nonces[0] != nonces[1] and all('unsafe' not in h['content-security-policy'] for h in page_headers))
html = fetch('/?theme=light&tenant=both')[2].decode()
check('every stylesheet and the module carry sha256 SRI; ImportMap and module carry the nonce',
      len(re.findall(r'<link rel="stylesheet"[^>]+integrity="sha256-', html)) == 4 and 'type="module"' in html
      and 'integrity="sha256-' in html.split('type="module"')[1] and html.count('nonce="') >= 3)

# ---- Browser layer ---------------------------------------------------------------------------------------
UNSTYLED = 'rgba(0, 0, 0, 0)'
expected = {mode: json.loads(fetch('/__expected?theme=' + mode)[2]) for mode in ('light', 'dark')}


def verify(label, rows, mode, tenants, styled=True, module=True):
    check(f'{label}: browser produced results for all seven widths', rows is not None and [r['w'] for r in rows] == WIDTHS)
    if rows is None:
        return
    exp = expected[mode]
    for row in rows:
        tag = f"{label} @{row['w']}px"
        check(f'{tag}: no horizontal scroll', row['sw'] <= row['iw'], f"scroll {row['sw']} > {row['iw']}")
        check(f'{tag}: no CSP violations', row['csp'] == [], str(row['csp']))
        if styled:
            check(f'{tag}: computed page colours', row['bg'] == exp['page'] and row['color'] == exp['text'], f"{row['bg']} {row['color']}")
            check(f'{tag}: base button', row['base']['bg'] == exp['button'] and row['base']['radius'] == exp['radius'], str(row['base']))
            for tenant in tenants:
                t = row[tenant]
                check(f'{tag}: tenant {tenant} computed style',
                      t is not None and t['bg'] == exp['tenants'][tenant]['button'] and t['radius'] == exp['tenants'][tenant]['radius'], str(t))
            if len(tenants) == 2:
                check(f'{tag}: tenants independent', row['alpha']['bg'] != row['beta']['bg'] and row['alpha']['radius'] != row['beta']['radius'])
        else:
            check(f'{tag}: stylesheet blocked by SRI (unstyled)', row['bg'] == UNSTYLED, row['bg'])
        check(f'{tag}: ImportMap and module ' + ('ran' if module else 'did not run'),
              (row['module'] == 'ok' and row['moduleText'] == 'Hello from Assets module') if module
              else (row['module'] == '' and row['moduleText'] == 'module pending'), f"{row['module']!r} {row['moduleText']!r}")


for mode, scheme in (('light', 1), ('dark', 0)):
    for tenant, tenants in (('none', []), ('alpha', ['alpha']), ('beta', ['beta']), ('both', ['alpha', 'beta'])):
        verify(f'{mode}/{tenant}', browse(f'theme={mode}&tenant={tenant}', scheme), mode, tenants)
for mode, scheme in (('light', 1), ('dark', 0)):
    verify(f'auto(system {mode})', browse('tenant=both', scheme), mode, ['alpha', 'beta'])

# ---- Negative controls -----------------------------------------------------------------------------------
verify('control badcss (wrong stylesheet SRI)', browse('theme=light&control=badcss', 1), 'light', [], styled=False)
verify('control badmodule (wrong module SRI)', browse('theme=light&control=badmodule', 1), 'light', [], module=False)
verify('control noimportmap (bare specifier unresolved)', browse('theme=light&control=noimportmap', 1), 'light', [], module=False)
rows = browse('theme=light&control=inline', 1)
check('control inline: harness ran', rows is not None)
if rows:
    for row in rows:
        check(f"control inline @{row['w']}px: inline script and style attribute were blocked and reported",
              'script-src-elem' in row['csp'] and 'style-src-attr' in row['csp'] and row['inline'] == '', str(row['csp']))

print(f"\n{'FAILURES: ' + str(len(failures)) if failures else 'ALL CHECKS PASSED'}")
sys.exit(1 if failures else 0)
