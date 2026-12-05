"""Quantitative evaluation: tests every hypothesis (H1-H5) and checks every objective target (O1-O6) from the proposal.
Usage:  python eval/analyze.py --data eval/data --out eval/results

Expected files in --data (see eval/templates for the exact columns):
  sus.csv        participant, q1..q10 (1-5)                 -> O5 / H1
  tam.csv        participant, pu1-3, eou1-3, int1-3 (1-5)   -> O5 / H5, Cronbach's alpha
  tasks.csv      participant, task, method (manual|lms), seconds -> O6 / H2
  ai_drafts.csv  status (accepted|edited|rejected), rating    -> O4 / H4 (export: Reports > AI data > AI drafts CSV)
  acceptance.csv id, priority (must|should|could), requirement, result (pass|fail)  -> O1
Optional:  ../ml/model/metrics.json (O3 / H3)  and  ../tests/load/last_result.json (O2).
Small samples: normality is checked with Shapiro-Wilk; a Wilcoxon test is used when it fails. Report effect sizes and confidence intervals."""
import argparse, json, os, math
import numpy as np, pandas as pd
from scipy import stats

ap = argparse.ArgumentParser(); ap.add_argument('--data', default='eval/data'); ap.add_argument('--out', default='eval/results')
ap.add_argument('--model-metrics', default='ml/model/metrics.json'); ap.add_argument('--load', default='tests/load/last_result.json')
a = ap.parse_args(); os.makedirs(a.out, exist_ok=True)
ALPHA = 0.05; R = {}; lines = ['# Evaluation results', '']
def read(name):
    f = os.path.join(a.data, name); return pd.read_csv(f, encoding='utf-8-sig') if os.path.isfile(f) else None
def say(s=''): lines.append(s); print(s)
def p_fmt(p): return 'p < .001' if p is not None and p < 0.001 else (f'p = {p:.3f}' if p is not None else 'p = n/a')
def mean_ci(x, conf=0.95):
    x = np.asarray(x, float); m = x.mean(); se = stats.sem(x) if len(x) > 1 else float('nan'); h = se * stats.t.ppf((1 + conf) / 2, len(x) - 1) if len(x) > 1 else float('nan'); return m, m - h, m + h
def cronbach(df):
    df = df.dropna(); k = df.shape[1]
    return float(k / (k - 1) * (1 - df.var(ddof=1).sum() / df.sum(axis=1).var(ddof=1))) if k > 1 and len(df) > 2 else float('nan')
def power_n(d, power=0.8, alpha=0.05):
    """Smallest number of pairs for a two-sided paired / one-sample t-test to detect effect size d."""
    for n in range(3, 500):
        df = n - 1; nc = d * math.sqrt(n); tcrit = stats.t.ppf(1 - alpha / 2, df)
        if 1 - stats.nct.cdf(tcrit, df, nc) + stats.nct.cdf(-tcrit, df, nc) >= power: return n
def one_sample(x, mu, greater=True):
    """t-test or Wilcoxon against mu, chosen by Shapiro-Wilk. Returns dict."""
    x = np.asarray(x, float); d = x - mu; sw = stats.shapiro(d).pvalue if len(x) >= 3 and np.ptp(d) > 0 else 1.0
    alt = 'greater' if greater else 'less'
    if sw > ALPHA: t = stats.ttest_1samp(x, mu, alternative=alt); name, p = 't-test', t.pvalue; eff = ('Cohen d', float(d.mean() / d.std(ddof=1)))
    else:
        try: w = stats.wilcoxon(d, alternative=alt); name, p = 'Wilcoxon signed-rank', w.pvalue
        except ValueError: name, p = 'Wilcoxon signed-rank', None
        n = len(d); rk = stats.rankdata(np.abs(d)); eff = ('rank-biserial r', float((rk[d > 0].sum() - rk[d < 0].sum()) / rk.sum())) if rk.sum() else ('rank-biserial r', 0.0)
    return {'test': name, 'shapiro_p': float(sw), 'p': None if p is None else float(p), 'effect': eff}

# ---------- O5 / H1: SUS ----------
sus = read('sus.csv')
if sus is not None:
    q = sus[[f'q{i}' for i in range(1, 11)]].astype(float); rec = q.copy()
    for i in range(1, 11): rec[f'q{i}'] = q[f'q{i}'] - 1 if i % 2 else 5 - q[f'q{i}']
    sus_score = rec.sum(axis=1) * 2.5; m, lo, hi = mean_ci(sus_score); r = one_sample(sus_score, 68)
    R['H1'] = {'n': len(sus), 'mean': m, 'ci95': [lo, hi], **r, 'alpha_sus': cronbach(rec), 'meets_target': bool(m >= 68)}
    say('## O5 / H1: System Usability Scale'); say(f'n = {len(sus)}; mean SUS = {m:.1f} (95% CI {lo:.1f} to {hi:.1f}); benchmark 68. {r["test"]}: {p_fmt(r["p"])}, {r["effect"][0]} = {r["effect"][1]:.2f}. Cronbach alpha (SUS items) = {R["H1"]["alpha_sus"]:.2f}.')
    say(f'Target SUS >= 68: **{"met" if m >= 68 else "not met"}**; H1 (mean above 68): **{"supported" if (r["p"] is not None and r["p"] < ALPHA and m > 68) else "not supported"}**.'); say()

# ---------- O5 / H5: technology acceptance ----------
tam = read('tam.csv')
if tam is not None:
    sc = {'Perceived usefulness': ['pu1', 'pu2', 'pu3'], 'Perceived ease of use': ['eou1', 'eou2', 'eou3'], 'Intention to use': ['int1', 'int2', 'int3']}
    say('## O5: technology acceptance (1-5)'); R['TAM'] = {}
    for name, cols in sc.items():
        s = tam[cols].astype(float); mean = s.mean(axis=1).mean(); al = cronbach(s); R['TAM'][name] = {'mean': float(mean), 'alpha': al, 'mean_ok': bool(mean >= 3.5), 'alpha_ok': bool(al >= 0.70)}
        say(f'- {name}: mean {mean:.2f} (target >= 3.5: {"met" if mean >= 3.5 else "not met"}), Cronbach alpha {al:.2f} (target >= 0.70: {"met" if al >= 0.70 else "not met"})')
    pu = tam[sc['Perceived usefulness']].mean(axis=1); it = tam[sc['Intention to use']].mean(axis=1); rho, p = stats.spearmanr(pu, it)
    R['H5'] = {'rho': float(rho), 'p_two_sided': float(p), 'supported': bool(rho > 0 and p / 2 < ALPHA)}
    say(f'H5: Spearman rho (usefulness vs intention) = {rho:.2f}, {p_fmt(p / 2)} (one-sided). Positive relationship: **{"supported" if R["H5"]["supported"] else "not supported"}**.'); say()

# ---------- O6 / H2: task times ----------
tk = read('tasks.csv')
if tk is not None:
    say('## O6 / H2: time to complete administrative tasks')
    piv = tk.pivot_table(index='participant', columns='method', values='seconds', aggfunc='sum').dropna()
    man, lms = piv['manual'], piv['lms']; red = (man.median() - lms.median()) / man.median() * 100; r = one_sample(man - lms, 0, True)
    R['H2'] = {'pairs': len(piv), 'median_manual_s': float(man.median()), 'median_lms_s': float(lms.median()), 'median_reduction_pct': float(red), **r, 'meets_target': bool(red >= 30)}
    say(f'Total time over the five tasks, {len(piv)} participants: median manual {man.median():.0f} s, median LMS {lms.median():.0f} s, **{red:.0f}% reduction** (target >= 30%: {"met" if red >= 30 else "not met"}). Paired test ({r["test"]}): {p_fmt(r["p"])}, {r["effect"][0]} = {r["effect"][1]:.2f}. H2 (LMS faster): **{"supported" if (r["p"] is not None and r["p"] < ALPHA) else "not supported"}**.')
    say(); say('| Task | Median manual (s) | Median LMS (s) | Reduction |'); say('|---|---|---|---|'); R['tasks'] = {}
    for t, g in tk.groupby('task'):
        mm, ml = g[g.method == 'manual'].seconds.median(), g[g.method == 'lms'].seconds.median(); R['tasks'][t] = float((mm - ml) / mm * 100); say(f'| {t} | {mm:.0f} | {ml:.0f} | {(mm - ml) / mm * 100:.0f}% |')
    say()

# ---------- O4 / H4: AI quiz drafting ----------
dr = read('ai_drafts.csv')
if dr is not None:
    dr = dr[dr.status.isin(['accepted', 'edited', 'rejected'])]; n = len(dr); k = int((dr.status == 'accepted').sum())
    if n:
        bt = stats.binomtest(k, n, 0.60, alternative='greater'); ci = stats.binomtest(k, n).proportion_ci(confidence_level=0.95, method='wilson'); lt = stats.binomtest(k, n, 0.60, alternative='less').pvalue; rt = dr['rating'].dropna()
        R['H4'] = {'reviewed': n, 'accepted_as_is': k, 'edited': int((dr.status == 'edited').sum()), 'rejected': int((dr.status == 'rejected').sum()), 'share': k / n, 'ci95': [ci.low, ci.high], 'p': float(bt.pvalue), 'p_below_60': float(lt),
                   'mean_rating': float(rt.mean()) if len(rt) else None, 'meets_share': bool(k / n >= 0.60), 'meets_rating': bool(len(rt) and rt.mean() >= 3.5)}
        say('## O4 / H4: AI-drafted quiz questions')
        say(f'{n} drafts reviewed: {k} accepted without edits ({k / n:.0%}, 95% Wilson CI {ci.low:.0%} to {ci.high:.0%}), {R["H4"]["edited"]} edited, {R["H4"]["rejected"]} rejected. Exact binomial test against 60% (one-sided): {p_fmt(bt.pvalue)}.')
        say(f'H4 reads "at least 60%": the share is **{"not significantly below" if lt > ALPHA else "significantly below"}** 60% (one-sided {p_fmt(lt)}); the data {"also show it is significantly above 60%" if bt.pvalue < ALPHA else "are too few to show it is significantly above 60%, so state this as consistent with the target rather than proof"}.')
        say(f'Target >= 60% accepted without edits: **{"met" if k / n >= .6 else "not met"}**; mean instructor rating {rt.mean():.2f} (n = {len(rt)}; target >= 3.5: **{"met" if len(rt) and rt.mean() >= 3.5 else "not met"}**).' if len(rt) else 'No ratings recorded yet.'); say()

# ---------- O3 / H3: model ----------
if os.path.isfile(a.model_metrics):
    m = json.load(open(a.model_metrics)); b = m['best_model']; t = m['tests'].get(b + '_vs_rule_f1', {})
    R['H3'] = {'source': m['source'], 'best': b, 'recall': m['models'][b]['recall']['mean'], 'f1': m['models'][b]['f1']['mean'], 'rule_f1': m['models']['rule_baseline']['f1']['mean'], 'wilcoxon_p': t.get('wilcoxon_p_one_sided'), **m['meets_O3']}
    say('## O3 / H3: early-warning model'); say(f'Data: {m["source"]} ({m["rows"]} rows, {m["at_risk_share"]:.0%} at risk), {m["folds"]}-fold stratified CV. Best model: {b}: recall {R["H3"]["recall"]:.2f} (target >= 0.70: **{"met" if m["meets_O3"]["recall_at_least_0.70"] else "not met"}**), F1 {R["H3"]["f1"]:.2f} against rule baseline {R["H3"]["rule_f1"]:.2f} ({"above" if m["meets_O3"]["f1_above_rule"] else "not above"}); paired Wilcoxon on fold F1: {p_fmt(t.get("wilcoxon_p_one_sided"))}.')
    if 'synthetic' in m['source'].lower(): say('**These figures come from synthetic data and must not be reported as real-world performance.**')
    say()

# ---------- O2: load test, O1: acceptance ----------
if os.path.isfile(a.load):
    l = json.load(open(a.load)); R['O2'] = l; say('## O2: performance'); say(f'{l["users"]} concurrent users, {l["requests"]} requests, {l["errors"]} errors: median {l["median_s"]} s (target < 1 s), 95th percentile {l["p95_s"]} s (target < 2 s). **{"Met" if l["meets_O2"] else "Not met"}**.'); say()
acc = read('acceptance.csv')
if acc is not None and acc['result'].notna().any():
    t = acc[acc.result.notna()]; p = (t.result.str.lower() == 'pass'); must = t[t.priority.str.lower() == 'must']; mp = (must.result.str.lower() == 'pass')
    R['O1'] = {'tested': len(t), 'passed': int(p.sum()), 'share': float(p.mean()), 'must_share': float(mp.mean()) if len(must) else None, 'meets': bool(p.mean() >= .95 and (len(must) == 0 or mp.all()))}
    say('## O1: functional requirements'); say(f'{int(p.sum())} of {len(t)} requirements passed ({p.mean():.0%}; target >= 95%); must-have items: {mp.sum()} of {len(must)} ({"100%" if mp.all() else "below 100%"}). **{"Met" if R["O1"]["meets"] else "Not met"}**.'); say()
say('## Sample size'); say(f'Paired t-test, two-sided, alpha .05, power .80: {power_n(0.65)} pairs are needed to detect d = 0.65 (the proposal assumed about 20). Confirm with the number of participants actually recruited.')
json.dump(R, open(os.path.join(a.out, 'results.json'), 'w'), indent=1, default=float); open(os.path.join(a.out, 'results.md'), 'w').write('\n'.join(lines) + '\n')
