# AI components (deliverable D4)

## 1. Early-warning model
**Problem (P3).** Staff notice struggling students late because attendance, results and fees are kept apart.
**Output.** A probability (0-1) that an active student will drop out or fail, shown as high / medium / low with plain reasons ("attendance 62%, 35% of fees overdue").

**Features** (computed by `risk_features()` in `app/risk.php`)
| Feature | Meaning |
|---|---|
| `attendance_rate` | % of recorded sessions marked present or late |
| `avg_score` | marks earned / marks available over quizzes (best attempt), marked assignments and, for live scoring, exams |
| `fee_arrears_ratio` | unpaid part of invoices already due, divided by the total already due (0 to 1) |

**Label** (`risk_label()`): 1 if the enrolment was *dropped* or *completed with the lowest grade*; 0 if completed with a pass. The label is never computed from the 75% attendance rule, otherwise the rule baseline would win by construction.

**Avoiding leakage.** Training data is a *mid-course snapshot*: only sessions, quiz attempts, assignment submissions and invoices known at the midpoint of the batch are used, and the final exam is hidden (`risk_features($eid, $cutoff)`). Without this, the final grade would predict itself. State this in the thesis.

**Models.** Logistic regression (baseline, interpretable) and random forest (300 trees, depth 5), both with class weighting and median imputation. **Evaluation:** stratified 10-fold cross-validation (fewer folds if the minority class is small), accuracy, precision, recall, F1 of the at-risk class, confusion matrix; the rule baseline is scored on the same folds and F1 is compared with a paired Wilcoxon test (H3). Targets: recall >= 0.70 and F1 above the rule (O3).

**Deployment.** `train_model.py` writes `model.joblib` (used by `predict.py`) and `model_lr.json` (the same logistic regression as plain numbers). PHP uses Python if present, otherwise scores the JSON itself, otherwise falls back to the attendance rule, so the feature never breaks an institute PC that has no Python.

**Data sources, in order of preference**
1. Real records from participating institutes: Reports > AI data > *Early-warning CSV* (anonymised: student names and codes are replaced by a salted hash).
2. Public data to *validate the method* (`ml/prepare_uci.py`, UCI Student Performance; no fee data, so train with `--features attendance_rate,avg_score`). Report it as public data.
3. `ml/make_demo_data.py` is **synthetic** and exists only to test the pipeline. Never report its scores as real performance.

**Results on public data (UCI Student Performance, maths file, 395 students).** `python ml/prepare_uci.py ml/data/student-mat.csv ml/data/uci_mat_g1.csv` then `python ml/train_model.py --data ml/data/uci_mat_g1.csv --out ml/model_uci --features attendance_rate,avg_score --source "UCI maths G1 + absences"`. Assumptions: attendance = 100 - 100 x absences / 40; score = first-period grade G1; at risk = final grade G3 < 10 (32.9%).
| Model (10-fold CV) | Accuracy | Precision | Recall | F1 |
|---|---|---|---|---|
| Logistic regression | 0.836 | 0.718 | 0.831 | 0.764 |
| Random forest | 0.851 | 0.731 | 0.877 | 0.794 |
| Rule (attendance < 75%) | 0.656 | 0.456 | 0.231 | 0.297 |
Wilcoxon (F1 vs rule) p = 0.001. Transfer to the Portuguese file (`ml/transfer_check.py`): recall 0.92, precision 0.50, F1 0.65 (rule 0.16); students overlap between the two files, so this is not independent. G1 carries 87% of the feature importance. **This validates the method; it is not Sri Lankan institute data and has no fee feature. The model in `ml/model_uci/` must not be put into a live LMS without retraining on that institute's records.** The model that ships in `ml/model/` is the synthetic demo model.

**Limitations to write about.** Few at-risk cases make cross-validated scores unstable; institutes differ, so a model trained at one may not transfer; the model flags risk, it does not explain causes; labels depend on how each institute records drop-outs.

## 2. AI quiz drafting
**Flow.** Instructor selects lessons (or pastes text) -> `ai_draft_questions()` sends only that text to an LLM API with the instruction to use only facts in the text and return JSON -> every question is validated (`ai_clean_question()`: 2-6 options, answer in range, valid type) -> stored in `ai_drafts` as *pending* -> instructor accepts, edits or rejects each one and rates it 1-5 -> only accepted or edited questions are copied into `questions`.
**Safety.** No student data leaves the system. No draft reaches students unreviewed. Without internet or a key, manual quiz creation is unchanged.
**Measures (O4, H4).** Share accepted without edits (target >= 60%), mean instructor rating (target >= 3.5). Export: Reports > AI data > *AI drafts CSV*. "Edited" means the instructor changed the text, options or answer before accepting.
**Limitations.** Quality varies with lesson text and model; the model can still make a wrong answer key, which is why review is mandatory; needs internet and costs a small API fee.
