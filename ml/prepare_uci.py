"""Converts the public UCI 'Student Performance' file (student-mat.csv or student-por.csv, ';' separated; Cortez & Silva, 2008)
into the training format. The UCI data has no fee information, so train with  --features attendance_rate,avg_score .
  attendance_rate = 100 * (1 - absences / max_absences);  avg_score = mean(G1, G2) / 20 * 100;  at_risk = final grade G3 < 10 (fail).
G1 and G2 are earlier-period grades, so this is a mid-course prediction of the final result."""
import sys, pandas as pd
src, dst = sys.argv[1], sys.argv[2] if len(sys.argv) > 2 else 'data/uci_training.csv'
d = pd.read_csv(src, sep=';')
out = pd.DataFrame({'attendance_rate': (100 * (1 - d['absences'] / max(d['absences'].max(), 1))).round(1),
                    'avg_score': ((d['G1'] + d['G2']) / 2 / 20 * 100).round(1),
                    'at_risk': (d['G3'] < 10).astype(int)})
out.to_csv(dst, index=False); print(f'wrote {dst}: {len(out)} rows, at-risk {out.at_risk.mean():.1%}')
