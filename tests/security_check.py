"""Automated part of the security test (Table 7). Run against a TEST copy of the system:
   python tests/security_check.py --base http://127.0.0.1:8080/index.php --user admin --password yourpassword [--db-user root --db-name lms]
Checks: login required, CSRF token enforced, SQL-injection strings do not break pages or leak data, output is escaped (XSS),
passwords stored as hashes, session cookie flags reported. The manual checklist is in docs/SECURITY_CHECKLIST.md."""
import argparse, http.cookiejar, re, subprocess, urllib.error, urllib.parse, urllib.request

ap = argparse.ArgumentParser()
ap.add_argument('--base', default='http://127.0.0.1:8080/index.php'); ap.add_argument('--user', default='admin'); ap.add_argument('--password', default='admin123')
ap.add_argument('--db-user', default=None); ap.add_argument('--db-host', default=None); ap.add_argument('--db-name', default='lms'); a = ap.parse_args()
results = []
def check(name, ok, note=''): results.append((name, bool(ok), note)); print(('PASS ' if ok else 'FAIL ') + name + (f'  ({note})' if note else ''))

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kw): return None
def fetch(op, url, data=None):
    try:
        r = op.open(url, urllib.parse.urlencode(data).encode() if data else None, timeout=30); return r.status, r.read().decode('utf-8', 'replace'), r
    except urllib.error.HTTPError as e: return e.code, e.read().decode('utf-8', 'replace'), e

anon = urllib.request.build_opener(NoRedirect())
for route in ['dashboard', 'students', 'fees', 'backup', 'users', 'settings']:
    st, _, r = fetch(anon, f'{a.base}?r={route}')
    check(f'anonymous user cannot open {route}', st in (301, 302, 303) and 'login' in (r.headers.get('Location') or ''), f'HTTP {st}')

jar = http.cookiejar.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
_, page, _ = fetch(op, f'{a.base}?r=login'); tok = re.search(r'name="csrf" value="([a-f0-9]+)"', page).group(1)
st, _, _ = fetch(op, f'{a.base}?r=login', {'csrf': 'wrong', 'username': a.user, 'password': a.password}); check('login without a valid CSRF token is rejected', st == 419, f'HTTP {st}')
st, body, _ = fetch(op, f'{a.base}?r=login', {'csrf': tok, 'username': a.user, 'password': 'definitely-wrong'}); check('wrong password does not log in', 'name="username"' in body or 'Invalid' in body or 'incorrect' in body.lower())
fetch(op, f'{a.base}?r=login', {'csrf': tok, 'username': a.user, 'password': a.password})
st, body, _ = fetch(op, f'{a.base}?r=dashboard'); check('valid login reaches the dashboard', st == 200 and 'name="username"' not in body)
for c in jar:
    if c.name == 'lmssess': print(f'INFO session cookie: httponly={c.has_nonstandard_attr("HttpOnly")}, secure={c.secure}')

_, page, _ = fetch(op, f'{a.base}?r=students'); tok = re.search(r'name="csrf" value="([a-f0-9]+)"', page)
for route, data in [('students', {'action': 'delete', 'id': '1'}), ('fees', {'action': 'pay', 'invoice_id': '1', 'amount': '1'}), ('enrollments', {'action': 'status', 'id': '1', 'status': 'dropped'})]:
    st, _, _ = fetch(op, f'{a.base}?r={route}', data); check(f'POST to {route} without CSRF token is rejected', st == 419, f'HTTP {st}')

payloads = ["' OR '1'='1", "1; DROP TABLE students;--", "\" OR 1=1 --", "' UNION SELECT username,password_hash FROM users--"]
for route, param in [('students', 'q'), ('courses', 'q'), ('fees', 'q'), ('enrollments', 'q'), ('students', 'a'), ('assessments', 'id')]:
    for pl in payloads:
        st, body, _ = fetch(op, f'{a.base}?r={route}&{param}={urllib.parse.quote(pl)}')
        bad = st >= 500 or 'SQLSTATE' in body or '$2y$' in body
        if bad: check(f'SQL injection string in {route}?{param} handled safely', False, f'HTTP {st}')
check('SQL injection strings in search/filter parameters caused no errors or hash leaks', all(ok for n, ok, _ in results if n.startswith('SQL')))

xss = '<script>alert(1)</script>'
_, page, _ = fetch(op, f'{a.base}?r=students&q={urllib.parse.quote(xss)}'); check('script tag in a search box is escaped in the page', xss not in page)

st, _, r = fetch(anon, a.base.rsplit('/', 1)[0] + '/data/.keep'); srv = r.headers.get('Server', '')
if (not srv) or srv.startswith('PHP'): print('SKIP data/ folder protection: PHP built-in server ignores .htaccess; test it on Apache/XAMPP or PHPDesktop')
else: check('data/ files cannot be downloaded through the web server', st in (403, 404), f'HTTP {st}')

if a.db_user is not None:
    out = subprocess.run(['mysql', *([f'-h{a.db_host}'] if a.db_host else []), f'-u{a.db_user}', a.db_name, '-N', '-e', 'SELECT password_hash FROM users'], capture_output=True, text=True).stdout.split()
    check('every stored password is a bcrypt hash', out and all(h.startswith('$2y$') for h in out))
print(f'\n{sum(ok for _, ok, _ in results)}/{len(results)} checks passed'); raise SystemExit(0 if all(ok for _, ok, _ in results) else 1)
