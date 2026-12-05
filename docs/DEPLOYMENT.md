# Deployment guide (deliverable D6, part 2)
**Needs:** Windows PC, 4 GB RAM or more, MySQL or MariaDB (XAMPP is easiest), PHPDesktop or XAMPP's Apache. Python 3 is optional (only for the Python early-warning model).

1. **Database.** Start MySQL. Create nothing by hand: on first run the app creates database `lms` and loads `database/schema.sql`, then applies upgrades from `app/db.php`.
2. **Files.** Copy the project into PHPDesktop `www/` (or XAMPP `htdocs/lms/`). In `php.ini` enable `pdo_mysql`, `mbstring`, `curl` (curl only if AI drafting will be used) and `zip`.
3. **Settings.** Copy `app/config.local.example.php` to `app/config.local.php`. Change the database password if you set one. Add `AI_API_KEY` only if the institute wants AI quiz drafting.
4. **First login.** `admin` / `admin123`, then choose a new password. Fill Settings > Institute name, logo, grading scale.
5. **Python model (optional).** Install Python 3 and `pip install -r ml/requirements.txt` on the institute PC, or copy only `ml/model/model_lr.json` and use no Python at all. Copy the trained `ml/model/` folder from the developer laptop.
6. **Backups.** Backup page > Download full backup after the first week; keep a copy on a USB drive.
7. **Protect `data/`.** It holds backups with every student record. XAMPP/Apache: the provided `data/.htaccess` blocks it (AllowOverride must be on). PHPDesktop: open `http://localhost:PORT/data/.keep` in the browser; if it opens, hide the `data` folder in `settings.json` before real use.
8. **Check.** Dashboard > At-risk students > Update risk scores works; Assessments > a quiz > Draft with AI shows the panel; open Reports and export one CSV.
**Updating.** Replace the files, keep `app/config.local.php`, `data/` and `ml/model/`. The database upgrades itself on the next page load.
**Troubleshooting.** Blank page or database problem screen: check MySQL is running and `pdo_mysql` is enabled; the error and its line are in `data/error.log`. AI panel says "off": key missing. "Could not reach the AI service": no internet. Risk scores show "rule": no model files found in `ml/model/`.
