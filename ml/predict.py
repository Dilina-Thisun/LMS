"""Scores enrollments. Reads a JSON list from stdin: [{"attendance_rate":80,"avg_score":55,"fee_arrears_ratio":0.2}, ...]
Writes a JSON list of {"score": probability of being at risk}. Missing values are imputed with the training medians."""
import sys, json, os, warnings
warnings.filterwarnings('ignore')
import joblib, pandas as pd
bundle = joblib.load(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'model', 'model.joblib'))
rows = json.load(sys.stdin)
X = pd.DataFrame(rows).reindex(columns=bundle['features'])
X = X.apply(pd.to_numeric, errors='coerce')
p = bundle['model'].predict_proba(X)[:, 1]
print(json.dumps([{'score': round(float(v), 4)} for v in p]))
