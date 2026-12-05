"""Early-warning model: trains and evaluates the at-risk classifier (objective O3, hypothesis H3).

Input CSV columns: attendance_rate, avg_score, fee_arrears_ratio (optional), at_risk (0/1).
Models: logistic regression (baseline) and random forest, both with class weighting.
Evaluation: stratified k-fold cross-validation (10 folds, fewer if the minority class is small),
accuracy / precision / recall / F1 for the at-risk class, confusion matrix, and a comparison with the
rule baseline 'attendance below 75%' on the SAME folds. Paired Wilcoxon test on per-fold F1 (H3).

Outputs in --out: model.joblib, model_lr.json (for scoring without Python), metrics.json, metrics.md, confusion_matrix.png
"""
import argparse, json, os, warnings
import numpy as np, pandas as pd, joblib
from scipy.stats import wilcoxon
from sklearn.pipeline import Pipeline
from sklearn.impute import SimpleImputer
from sklearn.preprocessing import StandardScaler
from sklearn.linear_model import LogisticRegression
from sklearn.ensemble import RandomForestClassifier
from sklearn.model_selection import StratifiedKFold, cross_val_predict
from sklearn.metrics import accuracy_score, precision_score, recall_score, f1_score, confusion_matrix

warnings.filterwarnings('ignore')
ap = argparse.ArgumentParser()
ap.add_argument('--data', required=True)
ap.add_argument('--out', default='model')
ap.add_argument('--features', default='attendance_rate,avg_score,fee_arrears_ratio')
ap.add_argument('--folds', type=int, default=10)
ap.add_argument('--seed', type=int, default=42)
ap.add_argument('--source', default='unspecified', help="e.g. 'synthetic', 'institute-A real records', 'UCI student performance'")
ap.add_argument('--rule-threshold', type=float, default=75.0)
a = ap.parse_args()

feats = [f for f in a.features.split(',') if f]
df = pd.read_csv(a.data, encoding='utf-8-sig')
missing = [c for c in feats + ['at_risk'] if c not in df.columns]
if missing: raise SystemExit(f'Missing columns in {a.data}: {missing}')
X, y = df[feats], df['at_risk'].astype(int)
n_min = int(y.value_counts().min())
if n_min < 2: raise SystemExit('Need at least 2 examples of each class.')
k = max(2, min(a.folds, n_min))
cv = StratifiedKFold(n_splits=k, shuffle=True, random_state=a.seed)

def pipe(model, scale):
    steps = [('imp', SimpleImputer(strategy='median'))]
    if scale: steps.append(('sc', StandardScaler()))
    return Pipeline(steps + [('clf', model)])

models = {
    'logistic_regression': pipe(LogisticRegression(class_weight='balanced', max_iter=1000), True),
    'random_forest': pipe(RandomForestClassifier(n_estimators=300, max_depth=5, min_samples_leaf=3, class_weight='balanced_subsample', random_state=a.seed), False),
}

def rule_predict(frame):
    return (frame['attendance_rate'].fillna(frame['attendance_rate'].median()) < a.rule_threshold).astype(int).values if 'attendance_rate' in frame else np.zeros(len(frame), int)

def scores(yt, yp):
    return dict(accuracy=accuracy_score(yt, yp), precision=precision_score(yt, yp, zero_division=0), recall=recall_score(yt, yp, zero_division=0), f1=f1_score(yt, yp, zero_division=0))

folds = list(cv.split(X, y))
per_fold = {m: [] for m in list(models) + ['rule_baseline']}
for tr, te in folds:
    for name, mdl in models.items():
        mdl.fit(X.iloc[tr], y.iloc[tr]); per_fold[name].append(scores(y.iloc[te], mdl.predict(X.iloc[te])))
    per_fold['rule_baseline'].append(scores(y.iloc[te], rule_predict(X.iloc[te])))

def summary(rows):
    return {m: {'mean': float(np.mean([r[m] for r in rows])), 'sd': float(np.std([r[m] for r in rows], ddof=1)) if len(rows) > 1 else 0.0} for m in rows[0]}
result = {'source': a.source, 'rows': int(len(df)), 'at_risk_share': float(y.mean()), 'features': feats, 'folds': k, 'models': {}, 'tests': {}}
for name in per_fold:
    result['models'][name] = summary(per_fold[name])

# confusion matrices from out-of-fold predictions
cms = {}
for name, mdl in models.items():
    pred = cross_val_predict(mdl, X, y, cv=cv); cms[name] = confusion_matrix(y, pred).tolist()
cms['rule_baseline'] = confusion_matrix(y, rule_predict(X)).tolist()
result['confusion_matrix'] = {'labels': ['not at risk', 'at risk'], 'matrices': cms}

# H3: paired comparison of cross-validated F1 versus the rule baseline
base = [r['f1'] for r in per_fold['rule_baseline']]
for name in models:
    f = [r['f1'] for r in per_fold[name]]
    try: p = float(wilcoxon(f, base, alternative='greater').pvalue)
    except ValueError: p = None
    result['tests'][name + '_vs_rule_f1'] = {'mean_diff': float(np.mean(np.array(f) - np.array(base))), 'wilcoxon_p_one_sided': p}

# choose the best model by mean F1 (ties go to the simpler logistic regression)
best = max(models, key=lambda m: (round(result['models'][m]['f1']['mean'], 4), m == 'logistic_regression'))
result['best_model'] = best
result['meets_O3'] = {'recall_at_least_0.70': result['models'][best]['recall']['mean'] >= 0.70,
                      'f1_above_rule': result['models'][best]['f1']['mean'] > result['models']['rule_baseline']['f1']['mean']}

os.makedirs(a.out, exist_ok=True)
final = models[best].fit(X, y)
joblib.dump({'model': final, 'features': feats, 'best': best, 'source': a.source}, os.path.join(a.out, 'model.joblib'))

# plain-JSON logistic regression so PHP can score without Python
lr = models['logistic_regression'].fit(X, y)
imp, sc, clf = lr.named_steps['imp'], lr.named_steps['sc'], lr.named_steps['clf']
json.dump({'features': feats, 'median': imp.statistics_.tolist(), 'mean': sc.mean_.tolist(), 'scale': sc.scale_.tolist(),
           'coef': clf.coef_[0].tolist(), 'intercept': float(clf.intercept_[0]), 'source': a.source},
          open(os.path.join(a.out, 'model_lr.json'), 'w'), indent=1)
if hasattr(final.named_steps['clf'], 'feature_importances_'):
    result['feature_importance'] = dict(zip(feats, map(float, final.named_steps['clf'].feature_importances_)))
else:
    result['feature_importance'] = dict(zip(feats, map(float, final.named_steps['clf'].coef_[0])))
json.dump(result, open(os.path.join(a.out, 'metrics.json'), 'w'), indent=1)

# human-readable report + figure
L = [f"# Early-warning model results", f"", f"Data source: **{a.source}** · {len(df)} rows · at-risk share {y.mean():.1%} · {k}-fold stratified CV", f"",
     "| Model | Accuracy | Precision | Recall | F1 |", "|---|---|---|---|---|"]
for name, s in result['models'].items():
    L.append(f"| {name} | " + " | ".join(f"{s[m]['mean']:.3f} ± {s[m]['sd']:.3f}" for m in ['accuracy', 'precision', 'recall', 'f1']) + " |")
L += ["", f"Best model: **{best}**.", f"O3 check: recall ≥ 0.70 → {result['meets_O3']['recall_at_least_0.70']}; F1 above rule baseline → {result['meets_O3']['f1_above_rule']}.", ""]
for t, v in result['tests'].items(): L.append(f"- {t}: mean F1 difference {v['mean_diff']:+.3f}, one-sided Wilcoxon p = {v['wilcoxon_p_one_sided']}")
L += ["", "Feature importance / coefficients: " + ", ".join(f"{k_}={v:.3f}" for k_, v in result['feature_importance'].items())]
open(os.path.join(a.out, 'metrics.md'), 'w').write("\n".join(L) + "\n")
try:
    import matplotlib; matplotlib.use('Agg'); import matplotlib.pyplot as plt
    fig, ax = plt.subplots(1, 3, figsize=(10, 3.2))
    for axx, (name, cm) in zip(ax, cms.items()):
        axx.imshow(cm, cmap='Blues'); axx.set_title(name.replace('_', ' '), fontsize=9)
        axx.set_xticks([0, 1], ['pred no', 'pred yes']); axx.set_yticks([0, 1], ['actual no', 'actual yes'])
        for i in range(2):
            for j in range(2): axx.text(j, i, cm[i][j], ha='center', va='center')
    fig.tight_layout(); fig.savefig(os.path.join(a.out, 'confusion_matrix.png'), dpi=150)
except Exception as ex:
    print('figure skipped:', ex)
print(open(os.path.join(a.out, 'metrics.md')).read())
