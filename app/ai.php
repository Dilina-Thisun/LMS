<?php
/** AI-supported functions: quiz drafting through an external LLM API. Used only when the instructor asks for it. */

function ai_enabled(): bool { return defined('AI_API_KEY') && AI_API_KEY !== ''; }
function ai_model(): string { return defined('AI_MODEL') ? AI_MODEL : 'claude-sonnet-5-5'; }

/** True when a question array is well formed. Normalises it into the shape stored in `questions`. */
function ai_clean_question($q): ?array {
    if (!is_array($q)) return null;
    $type = $q['type'] ?? ''; $body = trim((string)($q['question'] ?? ''));
    if ($body === '' || !in_array($type, ['mcq', 'tf', 'short'], true)) return null;
    if ($type === 'mcq') {
        $opts = array_values(array_filter(array_map(fn($o) => trim((string)$o), (array)($q['options'] ?? [])), 'strlen'));
        $a = $q['answer'] ?? null;
        if (count($opts) < 2 || count($opts) > 6 || !is_numeric($a) || (int)$a < 1 || (int)$a > count($opts)) return null;
        return ['type' => 'mcq', 'body' => $body, 'options' => json_encode($opts, JSON_UNESCAPED_UNICODE), 'answer' => (string)((int)$a - 1)];
    }
    if ($type === 'tf') {
        $a = $q['answer'] ?? null; $a = is_bool($a) ? ($a ? 'true' : 'false') : strtolower(trim((string)$a));
        if (!in_array($a, ['true', 'false'], true)) return null;
        return ['type' => 'tf', 'body' => $body, 'options' => null, 'answer' => $a];
    }
    $a = trim((string)($q['answer'] ?? ''));
    return $a === '' ? null : ['type' => 'short', 'body' => $body, 'options' => null, 'answer' => $a];
}

/** Pull the first JSON object/array out of a model reply, tolerating code fences. */
function ai_extract_json(string $text) {
    $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)));
    $d = json_decode($text, true);
    if ($d !== null) return $d;
    if (preg_match('/\{.*\}|\[.*\]/s', $text, $m)) return json_decode($m[0], true);
    return null;
}

/**
 * Ask the LLM for draft questions based ONLY on $lessonText. Returns ['ok'=>bool, 'questions'=>[...], 'error'=>string].
 * No student data is ever sent: just the lesson text.
 */
function ai_draft_questions(string $lessonText, int $count, array $types): array {
    if (!ai_enabled()) return ['ok' => false, 'error' => 'AI drafting is switched off. Add AI_API_KEY to app/config.local.php.'];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'The PHP curl extension is not enabled (php.ini: extension=curl).'];
    $lessonText = mb_substr(trim($lessonText), 0, 12000);
    if (mb_strlen($lessonText) < 80) return ['ok' => false, 'error' => 'Lesson text is too short to draft questions from (at least a few sentences).'];
    $count = max(1, min(10, $count));
    $types = array_values(array_intersect($types, ['mcq', 'tf', 'short'])) ?: ['mcq'];
    $system = "You write quiz questions for a small private education institute. Use ONLY facts stated in the lesson text; never add outside facts. "
        . "Write in the same language as the lesson text. Reply with JSON only (no prose, no markdown) in this exact shape: "
        . '{"questions":[{"type":"mcq","question":"...","options":["...","...","...","..."],"answer":2},'
        . '{"type":"tf","question":"...","answer":true},{"type":"short","question":"...","answer":"accepted answer | alternative"}]}. '
        . 'For mcq, "answer" is the 1-based number of the single correct option; give 3-4 plausible options. Short answers must be one or two words.';
    $user = "Write $count questions using these types only: " . implode(', ', $types) . ".\n\nLESSON TEXT:\n" . $lessonText;
    $payload = json_encode(['model' => ai_model(), 'max_tokens' => 2000, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]]);
    $ch = curl_init(defined('AI_ENDPOINT') ? AI_ENDPOINT : 'https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . AI_API_KEY, 'anthropic-version: 2023-06-01']]);
    $res = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($res === false) return ['ok' => false, 'error' => 'Could not reach the AI service (no internet?). You can still add questions by hand. (' . $err . ')'];
    $j = json_decode($res, true);
    if ($code !== 200) return ['ok' => false, 'error' => 'The AI service returned an error (' . $code . '): ' . ($j['error']['message'] ?? 'unknown')];
    $text = '';
    foreach (($j['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'text') $text .= $blk['text'];
    $data = ai_extract_json($text); $list = $data['questions'] ?? (is_array($data) && array_is_list($data) ? $data : []);
    $out = []; foreach ($list as $q) if ($c = ai_clean_question($q)) $out[] = $c;
    if (!$out) return ['ok' => false, 'error' => 'The AI reply could not be read. Please try again.'];
    return ['ok' => true, 'questions' => $out, 'model' => ai_model()];
}
