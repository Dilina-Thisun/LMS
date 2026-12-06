# Early-warning model results

Data source: **UCI Student Performance, maths file (Cortez and Silva 2008), G1 + absences** · 395 rows · at-risk share 32.9% · 10-fold stratified CV

| Model | Accuracy | Precision | Recall | F1 |
|---|---|---|---|---|
| logistic_regression | 0.836 ± 0.041 | 0.718 ± 0.053 | 0.831 ± 0.144 | 0.764 ± 0.077 |
| random_forest | 0.851 ± 0.032 | 0.731 ± 0.054 | 0.877 ± 0.097 | 0.794 ± 0.047 |
| rule_baseline | 0.656 ± 0.048 | 0.456 ± 0.120 | 0.231 ± 0.115 | 0.297 ± 0.114 |

Best model: **random_forest**.
O3 check: recall ≥ 0.70 → True; F1 above rule baseline → True.

- logistic_regression_vs_rule_f1: mean F1 difference +0.468, one-sided Wilcoxon p = 0.0009765625
- random_forest_vs_rule_f1: mean F1 difference +0.497, one-sided Wilcoxon p = 0.0009765625

Feature importance / coefficients: attendance_rate=0.126, avg_score=0.874
