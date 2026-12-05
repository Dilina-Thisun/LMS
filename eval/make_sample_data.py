"""SYNTHETIC participants, only to test analyze.py before real data exists. Never report these numbers."""
import numpy as np, pandas as pd, os
rng = np.random.default_rng(3); n = 24; os.makedirs('eval/sample', exist_ok=True)
good = rng.normal(0.8, 1, n)
sus = pd.DataFrame({'participant': [f'P{i + 1}' for i in range(n)]})
for i in range(1, 11): sus[f'q{i}'] = np.clip(np.round((4.1 if i % 2 else 1.9) + (0.5 if i % 2 else -0.5) * good + rng.normal(0, .7, n)), 1, 5).astype(int)
sus.to_csv('eval/sample/sus.csv', index=False)
tam = pd.DataFrame({'participant': sus.participant})
for pre, base in (('pu', 4.0), ('eou', 3.9), ('int', 3.8)):
    for j in range(1, 4): tam[f'{pre}{j}'] = np.clip(np.round(base + 0.5 * good + rng.normal(0, .6, n)), 1, 5).astype(int)
tam.to_csv('eval/sample/tam.csv', index=False)
rows = []
for p in sus.participant:
    for t, mu in (('enrol student', 240), ('record attendance', 300), ('record payment + receipt', 200), ('create + grade quiz', 600), ('outstanding fees report', 540)):
        s = rng.lognormal(0, .25); rows += [[p, t, 'manual', round(mu * s * rng.uniform(.9, 1.2))], [p, t, 'lms', round(mu * s * rng.uniform(.25, .6))]]
pd.DataFrame(rows, columns=['participant', 'task', 'method', 'seconds']).to_csv('eval/sample/tasks.csv', index=False)
st = rng.choice(['accepted', 'edited', 'rejected'], 40, p=[.62, .26, .12]); pd.DataFrame({'status': st, 'rating': np.clip(np.round(rng.normal(3.9, .8, 40)), 1, 5).astype(int)}).to_csv('eval/sample/ai_drafts.csv', index=False)
print('wrote eval/sample/*.csv (SYNTHETIC)')
