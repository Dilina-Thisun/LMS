"""Creates a SYNTHETIC training file so the pipeline can be tested before real institute data exists.
Results from this file must never be reported as real-world performance. Label it 'synthetic' in the thesis.

The label (at_risk) is drawn from a noisy latent dropout propensity, NOT from the 75% attendance rule,
so the rule baseline does not win by construction.
"""
import argparse, numpy as np, pandas as pd

ap = argparse.ArgumentParser()
ap.add_argument('--n', type=int, default=300)
ap.add_argument('--seed', type=int, default=42)
ap.add_argument('--out', default='data/demo_training.csv')
a = ap.parse_args()
rng = np.random.default_rng(a.seed)

ability = rng.normal(0, 1, a.n)                       # hidden student factor
att = np.clip(82 + 9 * ability + rng.normal(0, 9, a.n), 20, 100)
score = np.clip(62 + 14 * ability + rng.normal(0, 10, a.n), 5, 100)
money = rng.normal(0, 1, a.n)                         # hidden money-stress factor
arrears = np.clip(np.where(rng.random(a.n) < 0.35, np.clip(0.25 + 0.2 * money + rng.normal(0, .15, a.n), 0, 1), 0), 0, 1)

z = -1.7 - 0.06 * (att - 80) - 0.045 * (score - 60) + 2.6 * arrears + rng.normal(0, 0.6, a.n)
p = 1 / (1 + np.exp(-z))
y = (rng.random(a.n) < p).astype(int)

df = pd.DataFrame({'attendance_rate': att.round(1), 'avg_score': score.round(1), 'fee_arrears_ratio': arrears.round(3), 'at_risk': y})
df.to_csv(a.out, index=False)
print(f'wrote {a.out}: {len(df)} rows, at-risk share {y.mean():.1%}  (SYNTHETIC)')
