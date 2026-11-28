<?php
$f = get('f');
if (!preg_match('/^[a-f0-9]{16}\.[a-z0-9]{2,5}$/', $f) || !is_file(DATA_DIR . '/uploads/' . $f)) { http_response_code(404); exit('File not found.'); }
$path = DATA_DIR . '/uploads/' . $f; $size = filesize($path);
$mime = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
         'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'txt' => 'text/plain; charset=utf-8'][pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
session_write_close();
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
if (!in_array($mime, ['application/octet-stream'], true)) header('Content-Disposition: inline; filename="' . $f . '"');
else header('Content-Disposition: attachment; filename="' . $f . '"');
$start = 0; $end = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] !== '') $start = (int)$m[1];
    if ($m[2] !== '') $end = min((int)$m[2], $size - 1);
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); $end = $size - 1; }
    if ($start > $end) { http_response_code(416); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
$h = fopen($path, 'rb'); fseek($h, $start); $left = $end - $start + 1;
while ($left > 0 && !feof($h)) { $chunk = fread($h, min(8192, $left)); echo $chunk; $left -= strlen($chunk); }
fclose($h);
