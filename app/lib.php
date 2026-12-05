<?php
/* ---------- fallbacks so the app still works when optional PHP extensions (mbstring, ctype) are switched off ---------- */
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null, ?string $encoding = null): string {
        preg_match_all('/./us', $s, $m);
        return implode('', array_slice($m[0], $start, $length));
    }
}
if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $s, int $start, int $width, string $trim = '', ?string $encoding = null): string {
        preg_match_all('/./us', $s, $m); $c = array_slice($m[0], $start);
        if (count($c) <= $width) return implode('', $c);
        preg_match_all('/./us', $trim, $t);
        return implode('', array_slice($c, 0, max(0, $width - count($t[0])))) . $trim;
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $s, ?string $encoding = null): string { return strtolower($s); }
}
if (!function_exists('ctype_digit')) {
    function ctype_digit($t): bool { return is_string($t) && $t !== '' && preg_match('/^[0-9]+$/', $t) === 1; }
}
/* ---------- tiny query helpers ---------- */
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
function post(string $k, string $d = ''): string { return isset($_POST[$k]) && !is_array($_POST[$k]) ? trim($_POST[$k]) : $d; }
function get(string $k, string $d = ''): string { return isset($_GET[$k]) && !is_array($_GET[$k]) ? trim($_GET[$k]) : $d; }
const SNAME = "TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, '')))";

function money($n): string { return e(setting('currency')) . ' ' . number_format((float)$n, 2); }
function fdate(?string $d): string { return $d ? date('j M Y', strtotime($d)) : '—'; }
function pct($n): string { return $n === null ? '—' : round($n) . '%'; }
function sel($a, $b): string { return (string)$a === (string)$b ? 'selected' : ''; }
function chk($v): string { return $v ? 'checked' : ''; }

function require_admin(): void {
    $u = current_user();
    if (!$u || $u['role'] !== 'admin') { http_response_code(403); exit('Only an admin can open this page.'); }
}

/** A small POST form button: delete, issue, etc. Posts back to the current URL. */
function act_btn(string $action, array $fields, string $label, string $confirm = '', string $cls = ''): string {
    $h = '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
       . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="btn small ' . e($cls) . '">' . e($label) . '</button></form>';
}

/* ---------- paging, csv ---------- */
function paginate(string $sql, array $p = [], int $per = 20): array {
    $page = max(1, (int)($_GET['p'] ?? 1));
    $total = (int)val("SELECT COUNT(*) FROM ($sql) AS cnt", $p);
    $pages = max(1, (int)ceil($total / $per));
    $page = min($page, $pages);
    return ['rows' => rows("$sql LIMIT $per OFFSET " . (($page - 1) * $per), $p), 'total' => $total, 'page' => $page, 'pages' => $pages];
}
function pager(array $pg): string {
    if ($pg['pages'] < 2) return '';
    $h = '<nav class="pager">';
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($i !== 1 && $i !== $pg['pages'] && abs($i - $pg['page']) > 2) { if (abs($i - $pg['page']) === 3) $h .= '<span>…</span>'; continue; }
        $q = $_GET; $q['p'] = $i;
        $h .= '<a class="' . ($i === $pg['page'] ? 'on' : '') . '" href="index.php?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}
function csv_out(string $name, array $head, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $o = fopen('php://output', 'w');
    fputcsv($o, $head);
    foreach ($rows as $r) fputcsv($o, array_values($r));
    exit;
}

/* ---------- uploads ---------- */
function store_upload(array $f, array $ext = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'mp4', 'webm', 'mp3', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'txt']): ?string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) return null;
    if ($err !== UPLOAD_ERR_OK) { flash('err', 'Upload failed — the file may be bigger than the PHP upload limit (see README).'); return null; }
    $x = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($x, $ext, true)) { flash('err', "Files of type .$x are not allowed."); return null; }
    $dir = DATA_DIR . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $name = bin2hex(random_bytes(8)) . '.' . $x;
    return move_uploaded_file($f['tmp_name'], "$dir/$name") ? $name : null;
}
function upload_field(string $key): ?string {
    return isset($_FILES[$key]) && !is_array($_FILES[$key]['name']) ? store_upload($_FILES[$key]) : null;
}
function upload_at(string $key, $idx): ?string {
    if (!isset($_FILES[$key]['name'][$idx])) return null;
    $f = []; foreach (['name', 'tmp_name', 'error', 'size'] as $k) $f[$k] = $_FILES[$key][$k][$idx];
    return store_upload($f);
}
function image_data_uri(string $key, int $max = 262144): ?string {
    $f = $_FILES[$key] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { flash('err', 'Image upload failed.'); return null; }
    $info = @getimagesize($f['tmp_name']);
    if ($f['size'] > $max) { flash('err', 'Image must be under ' . round($max / 1024) . ' KB.'); return null; }
    if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) { flash('err', 'Use a PNG, JPG, GIF or WebP image.'); return null; }
    return 'data:' . $info['mime'] . ';base64,' . base64_encode(file_get_contents($f['tmp_name']));
}
function file_url(string $name): string { return url('file', ['f' => $name]); }

/* ---------- print pages (receipts, certificates, transcripts) ---------- */
function print_start(string $title, string $extraCss = ''): void {
    $accent = setting('accent');
    echo '<!doctype html><html lang="' . e(setting('language')) . '"><head><meta charset="utf-8"><title>' . e($title) . '</title>'
       . '<link rel="stylesheet" href="assets/app.css?v=' . APP_VERSION . '"><style>:root{--accent:' . e($accent) . ';--on-accent:' . on_color($accent) . '}' . $extraCss . '</style></head><body class="printpage">'
       . '<div class="noprint printbar"><button class="btn primary" onclick="window.print()">Print</button> <a class="btn" href="javascript:history.back()">Back</a></div>';
}
function print_end(): void { echo '</body></html>'; }
function letterhead(): string {
    $h = '<div class="letterhead">';
    if (setting('logo')) $h .= '<img src="' . e(setting('logo')) . '" alt="">';
    $h .= '<div><strong>' . e(setting('institute_name')) . '</strong><br><span class="muted">' . e(setting('address')) . '</span>';
    $contact = trim(setting('phone') . '  ' . setting('email'));
    if ($contact !== '') $h .= '<br><span class="muted">' . e($contact) . '</span>';
    return $h . '</div></div>';
}

/* ---------- domain: enrollments, progress, attendance, grades, fees ---------- */
function enrollment_info(int $eid): ?array {
    return row("SELECT e.*, b.name AS batch, b.course_id, b.instructor_id, c.title AS course, c.code AS course_code, s.code AS scode, " . SNAME . " AS sname
                FROM enrollments e JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id JOIN students s ON s.id=e.student_id WHERE e.id=?", [$eid]);
}
function course_lesson_count(int $cid): int {
    return (int)val('SELECT COUNT(*) FROM lessons l JOIN sections s ON s.id=l.section_id WHERE s.course_id=?', [$cid]);
}
function enrollment_progress(int $eid, int $cid): ?float {
    $tot = course_lesson_count($cid);
    if ($tot === 0) return null;
    return (int)val('SELECT COUNT(*) FROM lesson_progress WHERE enrollment_id=?', [$eid]) / $tot * 100;
}
function enrollment_attendance(int $eid): ?float {
    $tot = (int)val('SELECT COUNT(*) FROM att_marks WHERE enrollment_id=?', [$eid]);
    if ($tot === 0) return null;
    return (int)val("SELECT COUNT(*) FROM att_marks WHERE enrollment_id=? AND status IN ('P','L')", [$eid]) / $tot * 100;
}
function grade_for(float $pct): string {
    static $sc = null;
    if ($sc === null) $sc = rows('SELECT grade, min_pct FROM grade_scale ORDER BY min_pct DESC');
    foreach ($sc as $g) if ($pct >= $g['min_pct']) return $g['grade'];
    return $sc ? $sc[count($sc) - 1]['grade'] : '—';
}
/** Assessment results recorded for one enrollment: [type, title, earned, max]. Only items with a result count. */
function grade_items(int $eid): array {
    $e = row('SELECT b.course_id FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE e.id=?', [$eid]);
    if (!$e) return [];
    $cid = $e['course_id']; $items = [];
    foreach (rows('SELECT qz.title, (SELECT score FROM quiz_attempts a WHERE a.quiz_id=qz.id AND a.enrollment_id=? ORDER BY score DESC LIMIT 1) AS sc,
                   (SELECT total FROM quiz_attempts a WHERE a.quiz_id=qz.id AND a.enrollment_id=? ORDER BY score DESC LIMIT 1) AS tot
                   FROM quizzes qz WHERE qz.course_id=?', [$eid, $eid, $cid]) as $r)
        if ($r['sc'] !== null && $r['tot'] > 0) $items[] = ['Quiz', $r['title'], (float)$r['sc'], (float)$r['tot']];
    foreach (rows('SELECT a.title, a.max_marks, s.marks FROM assignments a JOIN submissions s ON s.assignment_id=a.id AND s.enrollment_id=? WHERE a.course_id=? AND s.marks IS NOT NULL', [$eid, $cid]) as $r)
        $items[] = ['Assignment', $r['title'], (float)$r['marks'], (float)$r['max_marks']];
    foreach (rows('SELECT x.title, x.max_marks, m.marks FROM exams x JOIN exam_marks m ON m.exam_id=x.id AND m.enrollment_id=? WHERE x.course_id=? AND m.marks IS NOT NULL', [$eid, $cid]) as $r)
        $items[] = ['Exam', $r['title'], (float)$r['marks'], (float)$r['max_marks']];
    return $items;
}
function enrollment_grade(int $eid): array {
    $items = grade_items($eid); $earn = $max = 0; $by = [];
    foreach ($items as [$t, , $e, $m]) { $earn += $e; $max += $m; $by[$t][0] = ($by[$t][0] ?? 0) + $e; $by[$t][1] = ($by[$t][1] ?? 0) + $m; }
    $pct = $max > 0 ? $earn / $max * 100 : null;
    $types = [];
    foreach (['Quiz', 'Assignment', 'Exam'] as $t) $types[$t] = isset($by[$t]) && $by[$t][1] > 0 ? $by[$t][0] / $by[$t][1] * 100 : null;
    return ['pct' => $pct, 'grade' => $pct === null ? '—' : grade_for($pct), 'items' => $items, 'types' => $types];
}
function invoice_paid(int $iid): float { return (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?', [$iid]); }
function invoice_sql(): string {
    return "SELECT i.*, s.code AS scode, " . SNAME . " AS sname, COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=i.id),0) AS paid
            FROM invoices i JOIN students s ON s.id=i.student_id";
}
function invoice_status(array $i): string {
    if ($i['paid'] >= $i['amount'] - 0.005) return 'paid';
    if ($i['due_date'] && $i['due_date'] < date('Y-m-d')) return 'overdue';
    return $i['paid'] > 0 ? 'partial' : 'due';
}
function badge(string $s): string {
    $cls = ['paid' => 'ok', 'active' => 'ok', 'completed' => 'ok', 'open' => 'ok', 'running' => 'ok', 'published' => 'ok', 'partial' => 'warn', 'draft' => 'warn',
            'overdue' => 'err', 'dropped' => 'err', 'cancelled' => 'err', 'inactive' => '', 'due' => '', 'alumni' => ''][$s] ?? '';
    return '<span class="badge ' . $cls . '">' . e(ucfirst($s)) . '</span>';
}
function next_certificate_no(): string {
    $y = date('Y'); $n = (int)val("SELECT COUNT(*) FROM certificates WHERE cert_no LIKE ?", ["CERT-$y-%"]) + 1;
    do { $no = sprintf('CERT-%s-%04d', $y, $n++); } while (val('SELECT 1 FROM certificates WHERE cert_no=?', [$no]));
    return $no;
}

/** Marks earned for one quiz answer (mcq / tf compared exactly, short answers case-insensitive against any accepted alternative). */
function grade_answer(array $q, $given): float {
    $given = is_string($given) ? trim($given) : $given;
    if ($given === '' || $given === null) return 0;
    if ($q['type'] === 'short') {
        foreach (explode('|', (string)$q['answer']) as $ok) if (mb_strtolower(trim($ok)) === mb_strtolower($given)) return (float)$q['marks'];
        return 0;
    }
    return (string)$given === (string)$q['answer'] ? (float)$q['marks'] : 0;
}
