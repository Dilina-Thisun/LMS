"""Converts the public UCI 'Student Performance' data (student-mat.csv / student-por.csv, ';' separated; Cortez and Silva, 2008;
CC BY 4.0) into the training format used by train_model.py.

  attendance_rate = max(0, 100 - 100 * absences / CAP)   CAP = sessions assumed per course (default 40; an ASSUMPTION, state it)
  avg_score       = G1 / 20 * 100        (--grades g1, default: first-period result only, the earliest warning)
               or (G1 + G2) / 2 / 20 * 100   (--grades g12: later warning, much easier)
  at_risk         = 1 if final grade G3 < 10 (fail on the 0-20 scale), else 0
The UCI data has no fee information, so train with  --features attendance_rate,avg_score .
Use ONE file for cross-validation: the same students appear in both files, so merging them would leak students between folds."""
import argparse, pandas as pd
ap = argparse.ArgumentParser()
ap.add_argument('src'); ap.add_argument('dst')
ap.add_argument('--grades', choices=['g1', 'g12'], default='g1'); ap.add_argument('--cap', type=float, default=40.0)
a = ap.parse_args()
d = pd.read_csv(a.src, sep=';')
score = d['G1'] if a.grades == 'g1' else (d['G1'] + d['G2']) / 2
out = pd.DataFrame({'attendance_rate': (100 - 100 * d['absences'] / a.cap).clip(lower=0).round(1),
                    'avg_score': (score / 20 * 100).round(1), 'at_risk': (d['G3'] < 10).astype(int)})
out.to_csv(a.dst, index=False); print(f'wrote {a.dst}: {len(out)} rows, at-risk {out.at_risk.mean():.1%}')
