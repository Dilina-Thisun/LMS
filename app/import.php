<?php
/** Bulk import of students from a CSV file (comma, semicolon or tab separated; UTF-8). One bad row never stops the others. */

const STUDENT_IMPORT_COLUMNS = ['code', 'first_name', 'last_name', 'gender', 'dob', 'nic', 'phone', 'email', 'address', 'guardian_name', 'guardian_phone', 'status'];

function import_header_name(string $h): string {
    $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h)));
    $h = preg_replace('/[^a-z0-9]+/', '_', $h); $h = trim($h, '_');
    $alias = ['firstname' => 'first_name', 'first' => 'first_name', 'given_name' => 'first_name', 'lastname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name',
              'date_of_birth' => 'dob', 'birth_date' => 'dob', 'birthday' => 'dob', 'telephone' => 'phone', 'mobile' => 'phone', 'e_mail' => 'email',
              'guardian' => 'guardian_name', 'parent' => 'guardian_name', 'parent_name' => 'guardian_name', 'guardian_phone_number' => 'guardian_phone', 'parent_phone' => 'guardian_phone',
              'student_code' => 'code', 'student_id' => 'code', 'sex' => 'gender'];
    return $alias[$h] ?? $h;
}

function import_date(string $v) {   // string date, null when empty, false when unreadable
    $v = trim($v); if ($v === '') return null;
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $f) { $d = DateTime::createFromFormat('!' . $f, $v); if ($d && $d->format($f) === $v) return $d->format('Y-m-d'); }
    return false;   // present but unreadable
}

/** @return array{added:int,skipped:int,errors:string[],fatal:?string} */
function students_import_csv(string $file, int $maxRows = 5000): array {
    $res = ['added' => 0, 'skipped' => 0, 'errors' => [], 'fatal' => null];
    $h = @fopen($file, 'r'); if (!$h) { $res['fatal'] = 'The file could not be read.'; return $res; }
    $line = fgets($h); if ($line === false || trim($line) === '') { fclose($h); $res['fatal'] = 'The file is empty.'; return $res; }
    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line); $delim = ',';
    foreach ([';', "\t"] as $d) if (substr_count($line, $d) > substr_count($line, $delim)) $delim = $d;
    $head = array_map('import_header_name', str_getcsv(rtrim($line, "\r\n"), $delim));
    $hasName = in_array('name', $head, true);
    if (!in_array('first_name', $head, true) && !$hasName) { fclose($h); $res['fatal'] = 'The first row must be a header with at least a first_name column (or a name column).'; return $res; }
    $prefix = setting('student_prefix', 'STU'); $n = 1; $now = date('Y-m-d H:i:s');
    $note = function (string $m) use (&$res) { if (count($res['errors']) < 8) $res['errors'][] = $m; };
    while (($cells = fgetcsv($h, 0, $delim)) !== false) {
        $n++; if ($n - 1 > $maxRows) { $note("Stopped after $maxRows rows."); break; }
        if (count($cells) === 1 && trim((string)$cells[0]) === '') continue;
        $r = []; foreach ($head as $i => $k) $r[$k] = trim((string)($cells[$i] ?? ''));
        if (($r['first_name'] ?? '') === '' && $hasName && ($r['name'] ?? '') !== '') {
            $p = preg_split('/\s+/', $r['name']); $r['last_name'] = count($p) > 1 ? array_pop($p) : ($r['last_name'] ?? ''); $r['first_name'] = implode(' ', $p);
        }
        if (($r['first_name'] ?? '') === '') { $res['skipped']++; $note("Row $n: no first name, skipped."); continue; }
        $code = $r['code'] ?? ''; $nic = $r['nic'] ?? '';
        if ($code !== '' && !preg_match('/^[A-Za-z0-9._-]{1,40}$/', $code)) { $res['skipped']++; $note("Row $n: code '$code' has unusual characters, skipped."); continue; }
        if ($code !== '' && val('SELECT COUNT(*) FROM students WHERE code=?', [$code])) { $res['skipped']++; $note("Row $n: code $code already exists, skipped."); continue; }
        if ($nic !== '' && val('SELECT COUNT(*) FROM students WHERE nic=?', [$nic])) { $res['skipped']++; $note("Row $n: NIC $nic already exists, skipped."); continue; }
        $dob = import_date($r['dob'] ?? ''); if ($dob === false) { $note("Row $n: date of birth '{$r['dob']}' not understood, left empty."); $dob = null; }
        $g = strtolower($r['gender'] ?? ''); $gender = in_array($g, ['m', 'male'], true) ? 'Male' : (in_array($g, ['f', 'female'], true) ? 'Female' : ($g === '' ? null : ucfirst($g)));
        $status = in_array(strtolower($r['status'] ?? ''), ['active', 'inactive', 'alumni'], true) ? strtolower($r['status']) : 'active';
        try {
            q('INSERT INTO students(code,first_name,last_name,gender,dob,nic,phone,email,address,guardian_name,guardian_phone,custom,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [$code !== '' ? $code : 'T' . uniqid(), $r['first_name'], $r['last_name'] ?? '', $gender, $dob, $nic, $r['phone'] ?? '', $r['email'] ?? '', $r['address'] ?? '', $r['guardian_name'] ?? '', $r['guardian_phone'] ?? '', '{}', $status, $now]);
            if ($code === '') { $id = (int)db()->lastInsertId(); q('UPDATE students SET code=? WHERE id=?', [$prefix . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]); }
            $res['added']++;
        } catch (Throwable $e) { $res['skipped']++; $note("Row $n: could not be saved."); if (defined('LMS_DEBUG_IMPORT')) $note($e->getMessage()); }
    }
    fclose($h); return $res;
}
