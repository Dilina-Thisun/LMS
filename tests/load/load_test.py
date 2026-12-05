"""Performance test for objective O2: page response time with N simulated concurrent users (default 20).
Targets: median < 1 s and 95th percentile < 2 s. Pure Python (no JMeter needed); the same scenario can be rebuilt in Apache JMeter.
Each virtual user logs in once, then opens the pages below in a loop. Use a database with realistic data (tests/seed_bulk.py).

  python tests/load/load_test.py --base http://localhost/index.php --user admin --password yourpassword --users 20 --rounds 5
"""
import argparse, concurrent.futures as cf, csv, http.cookiejar, json, re, statistics, time, urllib.parse, urllib.request

PAGES = ['dashboard', 'students', 'courses', 'batches', 'enrollments', 'attendance', 'fees', 'announcements', 'certificates', 'reports',
         'assessments', 'assessments&t=gradebook']

def opener():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def user_session(args, uid):
    op, times, errors = opener(), [], 0
    page = op.open(f'{args.base}?r=login').read().decode()
    tok = re.search(r'name="csrf" value="([a-f0-9]+)"', page).group(1)
    data = urllib.parse.urlencode({'csrf': tok, 'username': args.user, 'password': args.password}).encode()
    op.open(f'{args.base}?r=login', data).read()
    for _ in range(args.rounds):
        for p in PAGES:
            t0 = time.perf_counter()
            try:
                r = op.open(f'{args.base}?r={p}', timeout=30); body = r.read()
                ok = r.status == 200 and b'Something went wrong' not in body and b'name="username"' not in body
            except Exception:
                ok = False
            times.append(time.perf_counter() - t0); errors += 0 if ok else 1
    return times, errors

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', default='http://127.0.0.1:8080/index.php'); ap.add_argument('--user', default='admin'); ap.add_argument('--password', default='admin123')
    ap.add_argument('--users', type=int, default=20); ap.add_argument('--rounds', type=int, default=5); ap.add_argument('--out', default='tests/load/last_result.json')
    args = ap.parse_args()
    t0 = time.perf_counter()
    with cf.ThreadPoolExecutor(args.users) as ex: res = list(ex.map(lambda i: user_session(args, i), range(args.users)))
    wall = time.perf_counter() - t0
    all_t = sorted(t for r in res for t in r[0]); errs = sum(r[1] for r in res)
    q = lambda p: all_t[min(len(all_t) - 1, int(round(p * (len(all_t) - 1))))]
    out = {'users': args.users, 'requests': len(all_t), 'errors': errs, 'seconds': round(wall, 2), 'throughput_rps': round(len(all_t) / wall, 1),
           'median_s': round(statistics.median(all_t), 4), 'p95_s': round(q(0.95), 4), 'max_s': round(all_t[-1], 4),
           'meets_O2': statistics.median(all_t) < 1.0 and q(0.95) < 2.0 and errs == 0}
    json.dump(out, open(args.out, 'w'), indent=1); print(json.dumps(out, indent=1))
    return 0 if out['meets_O2'] else 1

if __name__ == '__main__': raise SystemExit(main())
