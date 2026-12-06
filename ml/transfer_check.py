"""Applies a trained model to a DIFFERENT prepared file (for example train on maths, test on Portuguese) and compares it with the rule baseline.
Usage: python transfer_check.py model_dir test.csv   (uses the features stored in the model)"""
import sys, json, warnings, joblib, pandas as pd, numpy as np
from sklearn.metrics import precision_score, recall_score, f1_score, accuracy_score, confusion_matrix
warnings.filterwarnings('ignore')
b = joblib.load(sys.argv[1] + '/model.joblib'); d = pd.read_csv(sys.argv[2]); y = d['at_risk']
p = b['model'].predict(d[b['features']]); r = (d['attendance_rate'] < 75).astype(int)
def sc(pr): return dict(accuracy=accuracy_score(y, pr), precision=precision_score(y, pr, zero_division=0), recall=recall_score(y, pr), f1=f1_score(y, pr))
res = {'rows': len(d), 'at_risk_share': float(y.mean()), 'model': sc(p), 'rule_baseline': sc(r), 'confusion_model': confusion_matrix(y, p).tolist()}
json.dump(res, open(sys.argv[1] + '/transfer.json', 'w'), indent=1); print(json.dumps(res, indent=1))
