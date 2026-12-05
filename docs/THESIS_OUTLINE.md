# Final report outline (deliverable D8) mapped to what already exists
Write results as they are, including targets that are not met. Examiners reward honest evaluation more than perfect numbers.

| Chapter | What to write | Evidence in this project |
|---|---|---|
| 1 Introduction | Problem P1-P5, aim, objectives O1-O6, scope, report structure | Proposal sections 1-3, 6.1-6.2 |
| 2 Literature review | LMS and Moodle/Google Classroom gaps; AI in education (Zawacki-Richter 2019, Romero & Ventura 2020, Luckin 2016); early-warning and dropout prediction (Kuzilek 2017, Cortez & Silva 2008); LLM-generated assessment questions; usability (SUS, TAM). Add Sri Lankan sources | Reference list in the proposal, to be extended to 25+ sources |
| 3 Methodology | Agile one-week sprints, MoSCoW, requirements, evaluation design (within-subjects, hypotheses, tests, sampling, ethics) | Proposal 4.4, 6.5, 6.6; sprint log (keep one) |
| 4 Requirements and design | Functional and non-functional requirements, use cases, ERD, architecture, UI mock-ups, sequence diagrams for enrol-pay-receipt and AI drafting | `database/schema.sql` (27 + 2 tables), `docs/ACCEPTANCE_CHECKLIST.csv`, proposal figures 1-3 |
| 5 Implementation | Modules, key code (fee/invoice logic, gradebook, attendance), security measures, translations, backup | `app/lib.php`, `app/pages/` |
| 6 AI components | Early-warning model (features, label, leakage control, CV, baseline) and quiz drafting (prompt design, validation, human review) | `docs/AI_COMPONENTS.md`, `ml/`, `app/ai.php`, `app/risk.php` |
| 7 Testing | Unit (`phpunit`), integration, acceptance (O1), performance (O2), security | `tests/`, `docs/SECURITY_CHECKLIST.md`, `tests/load/last_result.json` |
| 8 Evaluation | Participants, instruments, results per objective and hypothesis (tables from `eval/results/results.md`), model metrics and confusion matrix (`ml/model/metrics.md`, `confusion_matrix.png`) | `eval/analyze.py` |
| 9 Discussion | What the results mean, targets met and missed, comparison with literature, threats to validity (self-evaluation bias, small sample, synthetic or public data) | Proposal section 11 |
| 10 Conclusion and critical self-evaluation | Contributions, lessons, what you would do differently, future work (student portal, offline LLM, more features) | Reflective log kept weekly |
Appendices: consent form, questionnaires, ethics approval, user manual, deployment guide, ERD, selected code, raw data tables.

## Things examiners will probe (prepare answers)
1. *What data trained the model?* Say exactly: real institute records (how many rows, how many at risk), public data, or synthetic. Never present synthetic results as real.
2. *Is the label leaking into the features?* Explain the mid-course snapshot.
3. *Why compare with the 75% rule?* It is what institutes already do; the model must beat it to be worth adding.
4. *Why must the instructor review AI questions?* LLMs can produce wrong answer keys; acceptance rate measures draft quality.
5. *Which parts did you write and which tools helped?* Be ready to explain every module, and declare AI-assistant use as your campus policy requires.
6. *Why PHP and not Python for everything?* Deployment on an ordinary Windows PC with XAMPP/PHPDesktop; Python is only used for training and, optionally, scoring.
