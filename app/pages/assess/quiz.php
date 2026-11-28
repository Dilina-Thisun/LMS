<?php
$qtypes = ['mcq' => 'Multiple choice', 'tf' => 'True / False', 'short' => 'Short answer'];

function grade_answer(array $q, $given): float {
    $given = is_string($given) ? trim($given) : $given;
    if ($given === '' || $given === null) return 0;
    if ($q['type'] === 'short') {
        foreach (explode('|', (string)$q['answer']) as $ok) if (mb_strtolower(trim($ok)) === mb_strtolower($given)) return (float)$q['marks'];
        return 0;
    }
    return (string)$given === (string)$q['answer'] ? (float)$q['marks'] : 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save_quiz') {
        $id = (int)post('id'); if (post('title') === '' || !(int)post('course_id')) { flash('err', 'Choose a course and enter a title.'); redirect('assessments', ['t' => 'quizzes']); }
        if ($id) q('UPDATE quizzes SET course_id=?,title=?,pass_pct=?,minutes=? WHERE id=?', [(int)post('course_id'), post('title'), (int)post('pass_pct', '50'), (int)post('minutes'), $id]);
        else { q('INSERT INTO quizzes(course_id,title,pass_pct,minutes,created_at) VALUES(?,?,?,?,?)', [(int)post('course_id'), post('title'), (int)post('pass_pct', '50'), (int)post('minutes'), date('Y-m-d H:i:s')]); $id = (int)db()->lastInsertId(); }
        flash('ok', 'Quiz saved.'); redirect('assessments', ['t' => 'quiz', 'id' => $id]);
    }
    if ($act === 'delete_quiz') { q('DELETE FROM quizzes WHERE id=?', [(int)post('id')]); flash('ok', 'Quiz deleted.'); redirect('assessments', ['t' => 'quizzes']); }
    if ($act === 'save_question') {
        $qid = (int)post('quiz_id'); $id = (int)post('id'); $type = array_key_exists(post('type'), $qtypes) ? post('type') : 'mcq';
        $opts = null; $ans = post('answer');
        if ($type === 'mcq') {
            $o = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', post('options'))), 'strlen'));
            if (count($o) < 2 || !ctype_digit($ans) || (int)$ans < 1 || (int)$ans > count($o)) { flash('err', 'Multiple choice needs at least 2 options (one per line) and a correct option number within range.'); redirect('assessments', ['t' => 'quiz', 'id' => $qid, 'q' => $id ?: 'new']); }
            $opts = json_encode($o, JSON_UNESCAPED_UNICODE); $ans = (string)((int)$ans - 1);
        } elseif ($type === 'tf') { $ans = $ans === 'true' ? 'true' : 'false'; }
        elseif ($ans === '') { flash('err', 'Enter the accepted answer(s), separated by | if there are several.'); redirect('assessments', ['t' => 'quiz', 'id' => $qid, 'q' => $id ?: 'new']); }
        if (post('body') === '') { flash('err', 'Write the question.'); redirect('assessments', ['t' => 'quiz', 'id' => $qid, 'q' => $id ?: 'new']); }
        if ($id) q('UPDATE questions SET type=?,body=?,options=?,answer=?,marks=? WHERE id=?', [$type, post('body'), $opts, $ans, max(0, (float)post('marks', '1')), $id]);
        else q('INSERT INTO questions(quiz_id,type,body,options,answer,marks,sort) VALUES(?,?,?,?,?,?,?)', [$qid, $type, post('body'), $opts, $ans, max(0, (float)post('marks', '1')), 1 + (int)val('SELECT COALESCE(MAX(sort),0) FROM questions WHERE quiz_id=?', [$qid])]);
        flash('ok', 'Question saved.'); redirect('assessments', ['t' => 'quiz', 'id' => $qid, 'q' => 'new']);
    }
    if ($act === 'delete_question') { q('DELETE FROM questions WHERE id=?', [(int)post('id')]); redirect('assessments', ['t' => 'quiz', 'id' => (int)post('quiz_id')]); }
    if ($act === 'submit') {
        $quiz = row('SELECT * FROM quizzes WHERE id=?', [(int)post('quiz_id')]); $eid = (int)post('enrollment_id');
        if (!$quiz || !enrollment_info($eid)) { flash('err', 'Quiz or student not found.'); redirect('assessments', ['t' => 'quizzes']); }
        $score = 0; $total = 0; $ans = [];
        foreach (rows('SELECT * FROM questions WHERE quiz_id=?', [$quiz['id']]) as $qq) {
            $g = $_POST['a'][$qq['id']] ?? ''; $ans[$qq['id']] = $g; $total += $qq['marks']; $score += grade_answer($qq, $g);
        }
        q('INSERT INTO quiz_attempts(quiz_id,enrollment_id,score,total,taken_at,answers) VALUES(?,?,?,?,?,?)', [$quiz['id'], $eid, $score, $total, date('Y-m-d H:i:s'), json_encode($ans, JSON_UNESCAPED_UNICODE)]);
        $attemptId = (int)db()->lastInsertId();
        log_activity('quiz taken', $quiz['title']); redirect('assessments', ['t' => 'attempt', 'id' => $attemptId]);
    }
    if ($act === 'delete_attempt') { q('DELETE FROM quiz_attempts WHERE id=?', [(int)post('id')]); flash('ok', 'Attempt deleted.'); redirect('assessments', ['t' => 'quiz', 'id' => (int)post('quiz_id')]); }
}

view_start();
if ($t === 'take'):
    $quiz = row('SELECT q.*, c.title AS course FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE q.id=?', [(int)get('id')]);
    if (!$quiz) redirect('assessments', ['t' => 'quizzes']);
    $qs = rows('SELECT * FROM questions WHERE quiz_id=? ORDER BY sort, id', [$quiz['id']]); $eid = (int)get('e');
    $en = rows("SELECT e.id, " . SNAME . " AS sname, s.code, b.name AS batch FROM enrollments e JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id WHERE b.course_id=? AND e.status='active' ORDER BY s.first_name", [$quiz['course_id']]);
    $who = $eid ? enrollment_info($eid) : null; ?>
<div class="page-head"><div><h1><?= e($quiz['title']) ?></h1><p class="muted"><?= e($quiz['course']) ?> · <?= count($qs) ?> questions<?= $quiz['minutes'] ? ' · ' . (int)$quiz['minutes'] . ' min' : '' ?> · pass <?= (int)$quiz['pass_pct'] ?>%</p></div></div>
<?php if (!$qs): ?><p class="flash warn">Add questions before running this quiz.</p>
<?php elseif (!$who): ?>
<form method="get" class="panel form narrow"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="take"><input type="hidden" name="id" value="<?= $quiz['id'] ?>">
  <label>Who is taking it?<select name="e" required><option value="">Choose a student…</option><?php foreach ($en as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['sname']) ?> (<?= e($s['batch']) ?>)</option><?php endforeach; ?></select></label>
  <?php if (!$en): ?><p class="muted">No active students are enrolled in a batch of this course.</p><?php endif; ?><button class="btn primary">Start quiz</button></form>
<?php else: ?>
<form method="post" id="quizForm" class="quiz"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="quiz_id" value="<?= $quiz['id'] ?>"><input type="hidden" name="enrollment_id" value="<?= $who['id'] ?>">
  <div class="panel quizbar"><b><?= e($who['sname']) ?></b><?php if ($quiz['minutes']): ?><span class="timer" id="timer" data-sec="<?= (int)$quiz['minutes'] * 60 ?>">--:--</span><?php endif; ?></div>
  <?php foreach ($qs as $i => $qq): $o = $qq['options'] ? json_decode($qq['options'], true) : []; ?>
  <section class="panel"><p><b><?= $i + 1 ?>.</b> <?= nl2br(e($qq['body'])) ?> <small class="muted">(<?= round($qq['marks'], 1) ?> mark<?= $qq['marks'] == 1 ? '' : 's' ?>)</small></p>
    <?php if ($qq['type'] === 'mcq'): foreach ($o as $k => $opt): ?><label class="check opt"><input type="radio" name="a[<?= $qq['id'] ?>]" value="<?= $k ?>"> <?= e($opt) ?></label><?php endforeach;
    elseif ($qq['type'] === 'tf'): ?><label class="check opt"><input type="radio" name="a[<?= $qq['id'] ?>]" value="true"> True</label><label class="check opt"><input type="radio" name="a[<?= $qq['id'] ?>]" value="false"> False</label>
    <?php else: ?><input name="a[<?= $qq['id'] ?>]" autocomplete="off" placeholder="Type the answer"><?php endif; ?></section>
  <?php endforeach; ?>
  <button class="btn primary">Submit answers</button>
</form>
<script>(function(){var t=document.getElementById('timer');if(!t)return;var s=+t.dataset.sec,f=document.getElementById('quizForm');
function tick(){var m=Math.floor(s/60),x=s%60;t.textContent=(m<10?'0':'')+m+':'+(x<10?'0':'')+x;if(s<=0){f.submit();return;}s--;setTimeout(tick,1000);}tick();})();</script>
<?php endif; ?>

<?php elseif ($t === 'attempt'):
    $at = row('SELECT a.*, q.title, q.pass_pct, q.id AS qid, q.course_id FROM quiz_attempts a JOIN quizzes q ON q.id=a.quiz_id WHERE a.id=?', [(int)get('id')]);
    if (!$at) redirect('assessments', ['t' => 'quizzes']);
    $who = enrollment_info($at['enrollment_id']); $given = json_decode($at['answers'], true) ?: []; $pctv = $at['total'] > 0 ? $at['score'] / $at['total'] * 100 : 0; ?>
<div class="page-head"><div><h1><?= e($at['title']) ?> — result</h1><p class="muted"><?= e($who['sname'] ?? '') ?> · <?= fdate($at['taken_at']) ?></p></div><a class="btn" href="<?= url('assessments', ['t' => 'quiz', 'id' => $at['qid']]) ?>">Back to quiz</a></div>
<div class="stats3"><div><small>Score</small><b><?= round($at['score'], 1) ?> / <?= round($at['total'], 1) ?></b></div><div><small>Percent</small><b><?= round($pctv) ?>%</b></div><div><small>Result</small><b class="<?= $pctv >= $at['pass_pct'] ? 'pos' : 'neg' ?>"><?= $pctv >= $at['pass_pct'] ? 'Passed' : 'Not passed' ?></b></div></div>
<?php foreach (rows('SELECT * FROM questions WHERE quiz_id=? ORDER BY sort, id', [$at['qid']]) as $i => $qq):
    $o = $qq['options'] ? json_decode($qq['options'], true) : []; $g = $given[$qq['id']] ?? ''; $ok = grade_answer($qq, $g) > 0;
    $show = fn($v) => $qq['type'] === 'mcq' ? ($v === '' ? '—' : ($o[(int)$v] ?? '—')) : ($qq['type'] === 'tf' ? ($v === '' ? '—' : ucfirst($v)) : ($v === '' ? '—' : $v)); ?>
  <section class="panel <?= $ok ? 'right-ans' : 'wrong-ans' ?>"><p><b><?= $i + 1 ?>.</b> <?= e($qq['body']) ?></p>
    <p>Given: <b><?= e($show($g)) ?></b> <?= $ok ? '✓' : '✗' ?><?php if (!$ok): ?> · Correct: <b><?= e($qq['type'] === 'short' ? str_replace('|', ' / ', $qq['answer']) : $show($qq['answer'])) ?></b><?php endif; ?></p></section>
<?php endforeach; ?>

<?php elseif ($t === 'quiz'):
    $quiz = row('SELECT q.*, c.title AS course FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE q.id=?', [(int)get('id')]);
    if (!$quiz) redirect('assessments', ['t' => 'quizzes']);
    $qs = rows('SELECT * FROM questions WHERE quiz_id=? ORDER BY sort, id', [$quiz['id']]); $edq = get('q'); $eq = null;
    if (ctype_digit($edq)) $eq = row('SELECT * FROM questions WHERE id=?', [(int)$edq]);
    $et = $eq['type'] ?? 'mcq'; $eo = $eq && $eq['options'] ? implode("\n", json_decode($eq['options'], true)) : '';
    $ea = $eq ? ($eq['type'] === 'mcq' ? (string)((int)$eq['answer'] + 1) : $eq['answer']) : '';
    $atts = rows('SELECT a.*, ' . SNAME . ' AS sname FROM quiz_attempts a JOIN enrollments e ON e.id=a.enrollment_id JOIN students s ON s.id=e.student_id WHERE a.quiz_id=? ORDER BY a.id DESC LIMIT 30', [$quiz['id']]); ?>
<div class="page-head"><div><h1><?= e($quiz['title']) ?></h1><p class="muted"><?= e($quiz['course']) ?> · pass mark <?= (int)$quiz['pass_pct'] ?>%<?= $quiz['minutes'] ? ' · ' . (int)$quiz['minutes'] . ' min limit' : '' ?></p></div>
  <div class="row"><a class="btn primary" href="<?= url('assessments', ['t' => 'take', 'id' => $quiz['id']]) ?>">Run quiz</a><?= act_btn('delete_quiz', ['id' => $quiz['id']], 'Delete', 'Delete this quiz and all attempts?', 'danger') ?></div></div>
<div class="cols">
<section class="panel"><h2>Questions <span class="pill"><?= count($qs) ?></span></h2>
  <?php foreach ($qs as $i => $qq): ?><div class="qrow"><span><b><?= $i + 1 ?>.</b> <?= e($qq['body']) ?> <small class="muted">· <?= $qtypes[$qq['type']] ?> · <?= round($qq['marks'], 1) ?> pt</small></span>
    <span class="nowrap"><a class="small" href="<?= url('assessments', ['t' => 'quiz', 'id' => $quiz['id'], 'q' => $qq['id']]) ?>">Edit</a> <?= act_btn('delete_question', ['id' => $qq['id'], 'quiz_id' => $quiz['id']], '✕', 'Delete this question?', 'ghost') ?></span></div><?php endforeach; ?>
  <?php if (!$qs): ?><p class="muted">No questions yet — add the first one on the right.</p><?php endif; ?>
</section>
<form method="post" class="panel form" id="qForm"><?= csrf_field() ?><input type="hidden" name="action" value="save_question"><input type="hidden" name="quiz_id" value="<?= $quiz['id'] ?>"><input type="hidden" name="id" value="<?= (int)($eq['id'] ?? 0) ?>">
  <h2><?= $eq ? 'Edit question' : 'Add a question' ?></h2>
  <div class="grid2"><label>Type<select name="type" id="qtype"><?php foreach ($qtypes as $k => $l): ?><option value="<?= $k ?>" <?= sel($k, $et) ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>Marks<input type="number" step="0.5" min="0" name="marks" value="<?= e($eq['marks'] ?? 1) ?>"></label></div>
  <label>Question<textarea name="body" rows="2" required><?= e($eq['body'] ?? '') ?></textarea></label>
  <label class="q-mcq">Options <small class="muted">(one per line)</small><textarea name="options" rows="4"><?= e($eo) ?></textarea></label>
  <label class="q-mcq">Correct option number<input type="number" min="1" name="answer" value="<?= $et === 'mcq' ? e($ea) : '' ?>" data-for="mcq"></label>
  <label class="q-tf">Correct answer<select name="answer" data-for="tf"><option value="true" <?= sel('true', $ea) ?>>True</option><option value="false" <?= sel('false', $ea) ?>>False</option></select></label>
  <label class="q-short">Accepted answer(s) <small class="muted">(separate alternatives with |)</small><input name="answer" value="<?= $et === 'short' ? e($ea) : '' ?>" data-for="short"></label>
  <div class="row"><button class="btn primary">Save question</button><?php if ($eq): ?><a class="btn" href="<?= url('assessments', ['t' => 'quiz', 'id' => $quiz['id'], 'q' => 'new']) ?>">New question</a><?php endif; ?></div>
</form></div>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="save_quiz"><input type="hidden" name="id" value="<?= $quiz['id'] ?>"><input type="hidden" name="course_id" value="<?= $quiz['course_id'] ?>">
  <h2>Quiz settings</h2><label>Title<input name="title" value="<?= e($quiz['title']) ?>" required></label>
  <div class="grid2"><label>Pass mark %<input type="number" min="0" max="100" name="pass_pct" value="<?= (int)$quiz['pass_pct'] ?>"></label><label>Time limit (min, 0 = none)<input type="number" min="0" name="minutes" value="<?= (int)$quiz['minutes'] ?>"></label></div>
  <button class="btn">Save settings</button></form>
<section class="panel"><h2>Recent attempts</h2><?php if (!$atts): ?><p class="muted">No one has taken this quiz yet.</p><?php endif; ?>
  <table class="tbl"><?php foreach ($atts as $at): ?><tr><td><a href="<?= url('assessments', ['t' => 'attempt', 'id' => $at['id']]) ?>"><?= e($at['sname']) ?></a></td><td class="muted"><?= fdate($at['taken_at']) ?></td><td><?= round($at['score'], 1) ?> / <?= round($at['total'], 1) ?></td><td class="right"><?= act_btn('delete_attempt', ['id' => $at['id'], 'quiz_id' => $quiz['id']], '✕', 'Delete this attempt?', 'ghost') ?></td></tr><?php endforeach; ?></table></section>
<script>(function(){var s=document.getElementById('qtype');function f(){['mcq','tf','short'].forEach(function(k){document.querySelectorAll('.q-'+k).forEach(function(el){var on=s.value===k;el.style.display=on?'':'none';el.querySelectorAll('[name=answer]').forEach(function(i){i.disabled=!on});});});}
s.addEventListener('change',f);f();})();</script>

<?php else:
    $w = $cid ? 'WHERE q.course_id=' . $cid : '';
    $list = rows("SELECT q.*, c.title AS course, (SELECT COUNT(*) FROM questions x WHERE x.quiz_id=q.id) AS nq, (SELECT COUNT(*) FROM quiz_attempts a WHERE a.quiz_id=q.id) AS na FROM quizzes q JOIN courses c ON c.id=q.course_id $w ORDER BY q.id DESC");
    include __DIR__ . '/_head.php'; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="quizzes"><select name="course" onchange="this.form.submit()"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></form>
<div class="cols"><section class="panel flush"><?php if (!$list): ?><p class="empty">No quizzes yet.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Quiz</th><th>Course</th><th>Questions</th><th>Attempts</th></tr></thead><?php foreach ($list as $z): ?><tr><td><a href="<?= url('assessments', ['t' => 'quiz', 'id' => $z['id']]) ?>"><?= e($z['title']) ?></a></td><td><?= e($z['course']) ?></td><td><?= (int)$z['nq'] ?></td><td><?= (int)$z['na'] ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save_quiz"><h2>New quiz</h2>
  <label>Course<select name="course_id" required><option value="">Choose…</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></label>
  <label>Title<input name="title" required></label><div class="grid2"><label>Pass mark %<input type="number" name="pass_pct" value="50" min="0" max="100"></label><label>Time limit (min)<input type="number" name="minutes" value="0" min="0"></label></div>
  <button class="btn primary">Create quiz</button></form></div>
<?php endif;
view_end('Assessments');
