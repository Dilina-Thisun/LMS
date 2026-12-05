# Early-warning model results

Data source: **synthetic** · 400 rows · at-risk share 25.5% · 10-fold stratified CV

| Model | Accuracy | Precision | Recall | F1 |
|---|---|---|---|---|
| logistic_regression | 0.720 ± 0.064 | 0.474 ± 0.085 | 0.716 ± 0.096 | 0.568 ± 0.082 |
| random_forest | 0.728 ± 0.085 | 0.488 ± 0.135 | 0.639 ± 0.132 | 0.548 ± 0.124 |
| rule_baseline | 0.710 ± 0.071 | 0.455 ± 0.110 | 0.530 ± 0.108 | 0.485 ± 0.099 |

Best model: **logistic_regression**.
O3 check: recall ≥ 0.70 → True; F1 above rule baseline → True.

- logistic_regression_vs_rule_f1: mean F1 difference +0.083, one-sided Wilcoxon p = 0.0029296875
- random_forest_vs_rule_f1: mean F1 difference +0.064, one-sided Wilcoxon p = 0.009765625

Feature importance / coefficients: attendance_rate=-0.754, avg_score=-0.606, fee_arrears_ratio=0.557
