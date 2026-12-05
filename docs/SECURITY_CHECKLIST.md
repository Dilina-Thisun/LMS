# Security checklist (Table 7)
Run `python tests/security_check.py --db-user root` first (anonymous access, CSRF, SQL injection strings, XSS escaping, bcrypt hashes). Then tick the manual items on a **test copy**, never on live data.

| # | Check | Result |
|---|---|---|
| 1 | Anonymous user is redirected to login on every page (automated) | |
| 2 | POST without a CSRF token is rejected with HTTP 419 (automated) | |
| 3 | Search and filter fields given `' OR '1'='1` and similar cause no error or extra rows (automated) | |
| 4 | `<script>` typed into a name or search box is shown as text, not executed (automated for search; try a student name by hand) | |
| 5 | Passwords in the `users` table start with `$2y$` (automated with --db-user) | |
| 6 | Staff user cannot open Users, Backup or Settings by typing the URL | |
| 7 | Session cookie has HttpOnly and SameSite (set in `app/bootstrap.php`) | |
| 8 | Uploading a `.php` file as a lesson file or submission is refused or never executed | |
| 9 | `data/` and `ml/` cannot be opened from the browser (try `/data/backups/`). Apache/XAMPP use the `.htaccess` files provided; on PHPDesktop confirm by trying the URL and, if the file downloads, hide `data` in its `settings.json` | |
| 10 | The API key is only in `app/config.local.php`, not in Git (it is in `.gitignore`) | |
| 11 | The default `admin/admin123` login is changed on first use | |
| 12 | AI drafting sends only lesson text (read `app/ai.php`; no student fields in the request) | |
Known limit: the system is meant for a trusted LAN or one PC. If it is ever exposed to the internet, add HTTPS, a login rate limit and a reverse proxy first.
