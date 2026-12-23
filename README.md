# LMS 2.0 — PHP + MySQL edition

Single-PC (or LAN) learning management system. PHP 8 + MySQL/MariaDB. No internet needed: Chart.js and the QR library are bundled in `assets/vendor`.

## 1. Set up MySQL
You need a MySQL/MariaDB server running on the PC (XAMPP, Laragon, WAMP — PHPDesktop does not include one).
The app **creates the database and all tables itself** on first run. Default connection: host `127.0.0.1`, user `root`, empty password, database `lms`.

Different user/password/database name?
Copy `app/config.local.example.php` to `app/config.local.php` and edit it. (Keep your settings in that file so updates never overwrite them.)

### Importing the SQL by hand (optional)
- `database/schema.sql` — the **complete database**: creates the `lms` database, all 27 tables (with foreign keys and indexes), every default setting, the grading scale and the first admin account.
  In phpMyAdmin: **Import** tab → choose the file → Go. It is safe to import twice; nothing is overwritten.
  (Different database name? Change the two `lms` words near the top of the file.)
- `database/sample_data.sql` — **optional demo data** (2 courses, 2 batches, 5 students, fees, attendance, a quiz, grades) so you can try every screen.
  Click the `lms` database in phpMyAdmin first, then **Import**. Don't import it into a database that holds real records.
- You can skip both: the app creates everything automatically on first run.

## 2. Install in PHPDesktop (or any PHP server)
1. Copy this folder's contents into PHPDesktop's `www/` folder (so `www/index.php` exists).
2. In `php/php.ini` enable `extension=pdo_mysql` (required). Also recommended: `extension=mbstring`, `extension=zip` (full backups as .zip). The app still runs if mbstring is off.
   Any error is shown on screen with the file and line, and saved in `data/error.log`.
3. For lesson videos/PDFs set `upload_max_filesize = 200M` and `post_max_size = 200M`.
4. In `settings.json`: `"index_files": ["index.php"]`, `"404_handler": "/index.php"`.
5. Start MySQL, then `phpdesktop-chrome.exe`.

First login: `admin` / `admin123` — you must choose a new password immediately.

## What's inside
Dashboard (charts, overdue fees, low attendance) · Students (custom fields, photo, profile, CSV) · Courses (categories, sections, lessons: text/video/PDF/link/file) · Batches & instructors ·
Enrollment (fee plan → monthly invoices, lesson progress) · Assessments (auto-graded timed quizzes, assignments with files, exams, gradebook + CSV) · Attendance · Fees (invoices, partial payments,
printable receipts, statements) · Announcements · Certificates (QR code, verify by number) · Reports · Users (admin/staff) · Settings (branding, colours, light/dark, English/Sinhala/Tamil, modules on/off,
student fields, grading scale, receipt + certificate templates) · Backup.

## Backup & restore (no mysqldump needed)
Backup page → **Download full backup (.zip)** = database + uploaded files. A database copy is also saved daily to `data/backups` (last 7 kept).
Restore accepts that .zip (or a .sql made by this system), saves your current data first, and puts it back automatically if the restore fails.

## Where things live
- MySQL database `lms` — all records. `data/uploads/` — lesson files and submissions. `data/backups/` — daily + pre-restore copies. `data/error.log` — errors.
- `database/schema.sql` + `database/sample_data.sql` — SQL files · `app/db.php` — connection + upgrades · `app/lib.php` — shared logic (grades, progress, fees) · `app/pages/` — one file per screen · `app/lang/` — translations.

## Good to know
- Printing uses the browser print command. If PHPDesktop's window doesn't open the print dialog, press Ctrl+P, or open the same page in normal Chrome.
- Grade % = marks earned ÷ marks available over every quiz (best attempt), assignment and exam that has a result.
- Keep backups on a USB drive, not only on this PC.

## AI-supported functions (v2)
1. **Early-warning model** (`ml/`, `app/risk.php`): flags active students who may drop out or fail, from attendance rate, average assessment result and fee arrears. Dashboard → *At-risk students* → **Update risk scores**.
   Scoring order: Python model (`ml/predict.py`) → logistic regression coefficients scored in PHP (`ml/model/model_lr.json`, no Python needed) → rule "attendance below 75%". It is advice for staff; a teacher decides.
2. **AI quiz drafting** (`app/ai.php`, quiz page): the instructor picks lessons, an LLM drafts questions, the instructor accepts, edits or rejects each one. Needs internet only at that moment; set `AI_API_KEY` in `app/config.local.php`.

Train the model (once, on your laptop; copy `ml/model/` to the institute PC):
```
pip install -r ml/requirements.txt
python ml/make_demo_data.py                       # SYNTHETIC practice data, or export real data: Reports > AI data > Early-warning CSV
python ml/train_model.py --data ml/data/demo_training.csv --out ml/model --source synthetic
```
Public-data validation (UCI Student Performance, CC BY 4.0; files in `ml/data/`, results in `ml/model_uci/`): see `docs/AI_COMPONENTS.md`. To evaluate O3 on it: `python eval/analyze.py --model-metrics ml/model_uci/metrics.json`.
Set `define('RISK_PYTHON', 'C:/Python312/python.exe');` in `app/config.local.php` if `python` is not on the PATH. See `docs/AI_COMPONENTS.md`.

## Tests and evaluation
| What | How |
|---|---|
| Unit tests (fees, grading, AI validation, risk) | `phpunit` (uses database `lms_test`, created automatically) |
| Performance (O2) | `python tests/load/load_test.py --users 20` |
| Security (automated part) | `python tests/security_check.py --db-user root` + `docs/SECURITY_CHECKLIST.md` |
| Acceptance (O1) | fill `docs/ACCEPTANCE_CHECKLIST.csv` |
| Statistics (H1-H5, O1-O6) | `python eval/analyze.py --data eval/data` (templates in `eval/templates`) |
| Demo data (synthetic) | `python tests/seed_bulk.py \| mysql -uroot lms` |
Never load the synthetic seed into a database that holds real records.

## CI / CD (GitHub Actions)
- `.github/workflows/main.yml` runs on every push and pull request to `main`: PHP syntax check; PHPUnit with a MariaDB service and the Python ML pipeline (trained on synthetic data, so the Python scoring tests run); the evaluation script on synthetic participants; the automated security check; and the 20-user load test against the seeded demo database. Model metrics are uploaded as a build artifact.
- `.github/workflows/release.yml` is the delivery step: pushing a tag such as `v2.1.0` builds an installable zip (no tests, no local config, empty data folders) and attaches it to a GitHub Release. The system is installed offline on an institute PC, so a release zip is the deployment unit (see `docs/DEPLOYMENT.md`); there is no server to deploy to.

## Demo data: 100 synthetic students
`demo/students_100.csv` has 100 INVENTED students (made-up names, fake phone numbers and `example.invalid` emails, codes DM-001 to DM-100).
1. Students > **Import CSV** > choose `demo/students_100.csv` (this is also the way to load a real institute's student list).
2. `mysql -uroot lms < demo/demo_history.sql` adds 2 courses, 2 batches, 100 enrolments, attendance, quiz and exam results, invoices and payments.
3. Dashboard > At-risk students > **Update risk scores**; Reports > AI data > *Early-warning CSV* gives 70 finished enrolments (11 at risk) for the training pipeline.
4. Remove it all again: `mysql -uroot lms < demo/remove_demo.sql`. Regenerate with `python demo/make_demo.py`.
Never present this data as real institute data or as evaluation data.
