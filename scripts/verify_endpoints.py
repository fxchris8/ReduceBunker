import requests
import re
import sys

base = 'http://localhost:8080'
s = requests.Session()

print(f"=== TESTING WEBSITE ENDPOINTS AT {base} ===")

# 1. Login page
r1 = s.get(f'{base}/login', timeout=10)
print(f"1. GET /login -> HTTP {r1.status_code}")
assert r1.status_code == 200, f"Expected 200, got {r1.status_code}"

# 2. Extract CSRF token
m = re.search(r'name="_token"\s+value="([^"]+)"', r1.text)
token = m.group(1) if m else ''
print(f"2. Extracted CSRF token: {token[:12]}...")

# 3. Dev bypass login as adminBunker
r2 = s.post(f'{base}/auth/dev-bypass', data={'_token': token, 'username': 'adminBunker'}, allow_redirects=True, timeout=10)
print(f"3. POST /auth/dev-bypass -> HTTP {r2.status_code} (Redirected to: {r2.url})")
assert r2.status_code == 200, f"Expected 200, got {r2.status_code}"

endpoints = [
    ('/', 'Home / Dashboard'),
    ('/report-analysis', 'Maritime Report Analysis (Default RET)'),
    ('/report-analysis?vessel_id=LUZ&start_date=2025-09-01&end_date=2026-09-22', 'Report Analysis (LUZON)'),
    ('/report-analysis?vessel_id=RET&start_date=2025-09-22&end_date=2026-09-22', 'Report Analysis (Boundary Clipping 22/09/25-22/09/26)'),
    ('/report-analysis?vessel_id=ALL', 'Report Analysis (Fleet Overview 61 Ships)'),
    ('/consumption-analysis', 'Consumption Analysis'),
    ('/vessel-sisters', 'Vessel Sister Management'),
    ('/fuel-baseline', 'Baseline Management (Daftar Kapal / Baselines)'),
    ('/baseline-analysis', 'Baseline Analysis'),
    ('/baseline-analysis/RET', 'Baseline Detail for RET'),
    ('/refueling-planning', 'Refueling Planning'),
    ('/users', 'User Management'),
]

all_passed = True
for ep, label in endpoints:
    try:
        res = s.get(f'{base}{ep}', timeout=25)
        status_str = f"HTTP {res.status_code}"
        if res.status_code == 200:
            print(f"[OK] {label:<45} -> {status_str}")
        else:
            print(f"[FAIL] {label:<45} -> {status_str}")
            all_passed = False
    except Exception as e:
        print(f"[FAIL] {label:<45} -> EXCEPTION: {e}")
        all_passed = False

if all_passed:
    print("\n>>> ALL WEBSITE ENDPOINTS VERIFIED AND RESPONDING 200 OK! <<<")
else:
    print("\n>>> SOME ENDPOINTS FAILED! <<<")
    sys.exit(1)
