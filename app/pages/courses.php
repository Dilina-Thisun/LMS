<?php
$a = get('a', 'list');
$types = ['text' => 'Text / notes', 'video' => 'Video', 'pdf' => 'PDF', 'link' => 'External link', 'file' => 'Other file'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post('action');
    if ($act === 'save_course') {
        $id = (int)post('id'); $title = post('title');
        if ($title === '') { flash('err', 'Course title is required.'); redirect('courses', $id ? ['a' => 'edit', 'id' => $id] : ['a' => 'new']); }
        $v = [post('code'), $title, post('category_id') ?: null, post('description'), (float)post('fee'), post('duration'), post('status', 'draft')];
        if ($id) q('UPDATE courses SET code=?,title=?,category_id=?,description=?,fee=?,duration=?,status=? WHERE id=?', [...$v, $id]);
        else { q('INSERT INTO courses(code,title,category_id,description,fee,duration,status,created_at) VALUES(?,?,?,?,?,?,?,?)', [...$v, date('Y-m-d H:i:s')]); $id = (int)db()->lastInsertId(); }
        log_activity('course saved', $title); flash('ok', 'Course saved.'); redirect('courses', ['a' => 'view', 'id' => $id]);
    }
    if ($act === 'delete_course') {
        $id = (int)post('id');
        if ((int)val('SELECT COUNT(*) FROM batches WHERE course_id=?', [$id]) > 0) { flash('err', 'Delete or move this course\'s batches first.'); redirect('courses', ['a' => 'view', 'id' => $id]); }
        q('DELETE FROM courses WHERE id=?', [$id]); log_activity('course deleted', '#' . $id); flash('ok', 'Course deleted.'); redirect('courses');
    }
    if ($act === 'add_category') {
        if (post('name') !== '') { try { q('INSERT INTO categories(name) VALUES(?)', [post('name')]); flash('ok', 'Category added.'); } catch (PDOException $e) { flash('err', 'That category already exists.'); } }
        redirect('courses');
    }
    if ($act === 'delete_category') { q('DELETE FROM categories WHERE id=?', [(int)post('id')]); flash('ok', 'Category removed.'); redirect('courses'); }
    if ($act === 'save_section') {
        $cid = (int)post('course_id'); $id = (int)post('id');
        if (post('title') === '') { flash('err', 'Section title is required.'); redirect('courses', ['a' => 'view', 'id' => $cid]); }
        if ($id) q('UPDATE sections SET title=?, sort=? WHERE id=?', [post('title'), (int)post('sort'), $id]);
        else q('INSERT INTO sections(course_id,title,sort) VALUES(?,?,?)', [$cid, post('title'), 1 + (int)val('SELECT COALESCE(MAX(sort),0) FROM sections WHERE course_id=?', [$cid])]);
        redirect('courses', ['a' => 'view', 'id' => $cid]);
    }
    if ($act === 'delete_section') {
        $cid = (int)post('course_id'); q('DELETE FROM sections WHERE id=?', [(int)post('id')]); flash('ok', 'Section deleted.'); redirect('courses', ['a' => 'view', 'id' => $cid]);
    }
    if ($act === 'save_lesson') {
        $id = (int)post('id'); $sid = (int)post('section_id');
        $sec = row('SELECT * FROM sections WHERE id=?', [$sid]);
        if (!$sec || post('title') === '') { flash('err', 'Lesson title is required.'); redirect('courses', ['a' => 'view', 'id' => $sec['course_id'] ?? 0]); }
        $type = array_key_exists(post('type'), $types) ? post('type') : 'text';
        $file = upload_field('file');
        if ($id) {
            q('UPDATE lessons SET section_id=?,title=?,type=?,content=?,url=?,minutes=?,sort=? WHERE id=?', [$sid, post('title'), $type, post('content'), post('url'), (int)post('minutes'), (int)post('sort'), $id]);
            if ($file) q('UPDATE lessons SET file=? WHERE id=?', [$file, $id]);
        } else {
            q('INSERT INTO lessons(section_id,title,type,content,url,file,minutes,sort) VALUES(?,?,?,?,?,?,?,?)',
              [$sid, post('title'), $type, post('content'), post('url'), $file, (int)post('minutes'), 1 + (int)val('SELECT COALESCE(MAX(sort),0) FROM lessons WHERE section_id=?', [$sid])]);
        }
        flash('ok', 'Lesson saved.'); redirect('courses', ['a' => 'view', 'id' => $sec['course_id']]);
    }
    if ($act === 'delete_lesson') {
        $l = row('SELECT l.file, s.course_id FROM lessons l JOIN sections s ON s.id=l.section_id WHERE l.id=?', [(int)post('id')]);
        if ($l) { q('DELETE FROM lessons WHERE id=?', [(int)post('id')]); if ($l['file']) @unlink(DATA_DIR . '/uploads/' . $l['file']); }
        flash('ok', 'Lesson deleted.'); redirect('courses', ['a' => 'view', 'id' => $l['course_id'] ?? 0]);
    }
}

$cats = rows('SELECT * FROM categories ORDER BY name');
view_start();

if ($a === 'new' || $a === 'edit'):
    $c = $a === 'edit' ? row('SELECT * FROM courses WHERE id=?', [(int)get('id')]) : ['status' => 'draft', 'fee' => 0];
    if (!$c) { flash('err', 'Course not found.'); redirect('courses'); } ?>
<div class="page-head"><h1><?= $a === 'edit' ? 'Edit course' : 'New course' ?></h1></div>
<form method="post" class="panel form">
  <?= csrf_field() ?><input type="hidden" name="action" value="save_course"><input type="hidden" name="id" value="<?= (int)($c['id'] ?? 0) ?>">
  <div class="grid3">
    <label class="span2">Title *<input name="title" value="<?= e($c['title'] ?? '') ?>" required autofocus></label>
    <label>Course code<input name="code" value="<?= e($c['code'] ?? '') ?>"></label>
    <label>Category<select name="category_id"><option value="">—</option><?php foreach ($cats as $k): ?><option value="<?= $k['id'] ?>" <?= sel($k['id'], $c['category_id'] ?? '') ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></label>
    <label>Standard fee (<?= e(setting('currency')) ?>)<input type="number" step="0.01" min="0" name="fee" value="<?= e($c['fee']) ?>"></label>
    <label>Duration <small class="muted">(e.g. 3 months)</small><input name="duration" value="<?= e($c['duration'] ?? '') ?>"></label>
    <label>Status<select name="status"><option value="draft" <?= sel('draft', $c['status']) ?>>Draft</option><option value="published" <?= sel('published', $c['status']) ?>>Published</option></select></label>
    <label class="span3">Description<textarea name="description" rows="4"><?= e($c['description'] ?? '') ?></textarea></label>
  </div>
  <div class="row"><button class="btn primary">Save course</button><a class="btn" href="<?= url('courses') ?>">Cancel</a></div>
</form>

<?php elseif ($a === 'view'):
    $c = row('SELECT c.*, k.name AS category FROM courses c LEFT JOIN categories k ON k.id=c.category_id WHERE c.id=?', [(int)get('id')]);
    if (!$c) { flash('err', 'Course not found.'); redirect('courses'); }
    $secs = rows('SELECT * FROM sections WHERE course_id=? ORDER BY sort, id', [$c['id']]);
    $nl = course_lesson_count($c['id']); $mins = (int)val('SELECT COALESCE(SUM(l.minutes),0) FROM lessons l JOIN sections s ON s.id=l.section_id WHERE s.course_id=?', [$c['id']]);
    $batches = rows('SELECT b.*, (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id=b.id) AS n FROM batches b WHERE course_id=? ORDER BY b.id DESC', [$c['id']]); ?>
<div class="page-head"><div><h1><?= e($c['title']) ?></h1><p class="muted"><?= e($c['code']) ?><?= $c['category'] ? ' · ' . e($c['category']) : '' ?> · <?= badge($c['status']) ?> · <?= money($c['fee']) ?><?= $c['duration'] ? ' · ' . e($c['duration']) : '' ?></p></div>
  <div class="row"><a class="btn" href="<?= url('courses', ['a' => 'edit', 'id' => $c['id']]) ?>">Edit</a><a class="btn" href="<?= url('batches', ['a' => 'new', 'course' => $c['id']]) ?>">New batch</a>
  <?= act_btn('delete_course', ['id' => $c['id']], 'Delete', 'Delete this course?', 'danger') ?></div></div>
<?php if ($c['description']): ?><section class="panel"><?= nl2br(e($c['description'])) ?></section><?php endif; ?>
<div class="cols">
<section class="panel"><h2>Curriculum <span class="pill"><?= count($secs) ?> sections · <?= $nl ?> lessons<?= $mins ? ' · ' . round($mins / 60, 1) . ' h' : '' ?></span></h2>
  <?php foreach ($secs as $s): $ls = rows('SELECT * FROM lessons WHERE section_id=? ORDER BY sort, id', [$s['id']]); ?>
    <div class="sect">
      <div class="sect-head">
        <form method="post" class="inline grow"><?= csrf_field() ?><input type="hidden" name="action" value="save_section"><input type="hidden" name="id" value="<?= $s['id'] ?>"><input type="hidden" name="course_id" value="<?= $c['id'] ?>">
          <input name="sort" type="number" value="<?= (int)$s['sort'] ?>" class="sortbox" title="Order"><input name="title" value="<?= e($s['title']) ?>" class="plain"><button class="btn small">Rename</button></form>
        <?= act_btn('delete_section', ['id' => $s['id'], 'course_id' => $c['id']], 'Delete', 'Delete this section and its lessons?', 'danger') ?>
      </div>
      <ul class="lessons">
        <?php foreach ($ls as $l): ?><li><span class="tag"><?= e($types[$l['type']]) ?></span> <a href="<?= url('courses', ['a' => 'lesson', 'id' => $l['id']]) ?>"><?= e($l['title']) ?></a>
          <?php if ($l['minutes']): ?><small class="muted"><?= (int)$l['minutes'] ?> min</small><?php endif; ?><span class="grow"></span>
          <a class="small" href="<?= url('courses', ['a' => 'lesson_edit', 'id' => $l['id']]) ?>">Edit</a>
          <?= act_btn('delete_lesson', ['id' => $l['id']], '✕', 'Delete this lesson?', 'ghost') ?></li><?php endforeach; ?>
        <li><a class="small" href="<?= url('courses', ['a' => 'lesson_new', 'section' => $s['id']]) ?>">+ Add lesson</a></li>
      </ul>
    </div>
  <?php endforeach; ?>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="save_section"><input type="hidden" name="course_id" value="<?= $c['id'] ?>">
    <input name="title" placeholder="New section title" required><button class="btn">Add section</button></form>
</section>
<section class="panel"><h2>Batches</h2>
  <?php if (!$batches): ?><p class="muted">No batches yet. A batch is a class group running this course.</p><?php endif; ?>
  <table class="tbl"><?php foreach ($batches as $b): ?><tr><td><a href="<?= url('batches', ['a' => 'view', 'id' => $b['id']]) ?>"><?= e($b['name']) ?></a></td><td class="muted"><?= (int)$b['n'] ?> students</td><td><?= badge($b['status']) ?></td></tr><?php endforeach; ?></table>
  <p class="small"><a href="<?= url('assessments', ['t' => 'quizzes', 'course' => $c['id']]) ?>">Quizzes</a> · <a href="<?= url('assessments', ['t' => 'assignments', 'course' => $c['id']]) ?>">Assignments</a> · <a href="<?= url('assessments', ['t' => 'exams', 'course' => $c['id']]) ?>">Exams</a></p>
</section></div>

<?php elseif ($a === 'lesson_new' || $a === 'lesson_edit'):
    $l = $a === 'lesson_edit' ? row('SELECT l.*, s.course_id FROM lessons l JOIN sections s ON s.id=l.section_id WHERE l.id=?', [(int)get('id')]) : ['type' => 'text', 'section_id' => (int)get('section')];
    if (!$l) { flash('err', 'Lesson not found.'); redirect('courses'); }
    $sec = row('SELECT * FROM sections WHERE id=?', [$l['section_id']]); if (!$sec) redirect('courses');
    $others = rows('SELECT id, title FROM sections WHERE course_id=? ORDER BY sort, id', [$sec['course_id']]); ?>
<div class="page-head"><h1><?= $a === 'lesson_edit' ? 'Edit lesson' : 'New lesson' ?></h1></div>
<form method="post" enctype="multipart/form-data" class="panel form" id="lessonForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="save_lesson"><input type="hidden" name="id" value="<?= (int)($l['id'] ?? 0) ?>">
  <div class="grid3">
    <label class="span2">Title *<input name="title" value="<?= e($l['title'] ?? '') ?>" required autofocus></label>
    <label>Section<select name="section_id"><?php foreach ($others as $o): ?><option value="<?= $o['id'] ?>" <?= sel($o['id'], $l['section_id']) ?>><?= e($o['title']) ?></option><?php endforeach; ?></select></label>
    <label>Type<select name="type" id="ltype"><?php foreach ($types as $k => $lbl): ?><option value="<?= $k ?>" <?= sel($k, $l['type']) ?>><?= $lbl ?></option><?php endforeach; ?></select></label>
    <label>Minutes<input type="number" min="0" name="minutes" value="<?= (int)($l['minutes'] ?? 0) ?>"></label>
    <label>Order<input type="number" name="sort" value="<?= (int)($l['sort'] ?? 0) ?>"></label>
    <label class="span3 t-link t-video">Link / URL<input name="url" value="<?= e($l['url'] ?? '') ?>" placeholder="https://…"></label>
    <label class="span3 t-video t-pdf t-file">Upload file <?= !empty($l['file']) ? '<small class="muted">(a file is attached; choose a new one to replace it)</small>' : '' ?><input type="file" name="file"></label>
    <label class="span3 t-text">Notes / content<textarea name="content" rows="8"><?= e($l['content'] ?? '') ?></textarea></label>
  </div>
  <p class="muted small">This machine is offline, so uploaded files and notes work best. Web links open in the browser when internet is available.</p>
  <div class="row"><button class="btn primary">Save lesson</button><a class="btn" href="<?= url('courses', ['a' => 'view', 'id' => $sec['course_id']]) ?>">Cancel</a></div>
</form>
<script>
(function(){var s=document.getElementById('ltype');function f(){document.querySelectorAll('#lessonForm [class*="t-"]').forEach(function(el){el.style.display=el.classList.contains('t-'+s.value)?'':'none'});}
s.addEventListener('change',f);f();})();
</script>

<?php elseif ($a === 'lesson'):
    $l = row('SELECT l.*, s.course_id, s.title AS section, c.title AS course FROM lessons l JOIN sections s ON s.id=l.section_id JOIN courses c ON c.id=s.course_id WHERE l.id=?', [(int)get('id')]);
    if (!$l) { flash('err', 'Lesson not found.'); redirect('courses'); } ?>
<div class="page-head"><div><h1><?= e($l['title']) ?></h1><p class="muted"><a href="<?= url('courses', ['a' => 'view', 'id' => $l['course_id']]) ?>"><?= e($l['course']) ?></a> · <?= e($l['section']) ?></p></div>
  <a class="btn" href="<?= url('courses', ['a' => 'lesson_edit', 'id' => $l['id']]) ?>">Edit</a></div>
<section class="panel lesson">
<?php if ($l['type'] === 'video' && $l['file']): ?><video controls src="<?= e(file_url($l['file'])) ?>"></video>
<?php elseif ($l['type'] === 'pdf' && $l['file']): ?><iframe src="<?= e(file_url($l['file'])) ?>" title="PDF"></iframe><p class="small"><a href="<?= e(file_url($l['file'])) ?>" target="_blank">Open in a new tab</a></p>
<?php elseif ($l['file']): ?><p><a class="btn" href="<?= e(file_url($l['file'])) ?>">Download attached file</a></p><?php endif; ?>
<?php if ($l['url']): ?><p><a class="btn" href="<?= e($l['url']) ?>" target="_blank" rel="noopener">Open link</a> <span class="muted"><?= e($l['url']) ?></span></p><?php endif; ?>
<?php if ($l['content']): ?><div class="prose"><?= nl2br(e($l['content'])) ?></div><?php endif; ?>
</section>

<?php else:
    $qs = get('q'); $cat = get('cat'); $st = get('status'); $w = ['1=1']; $p = [];
    if ($qs !== '') { $w[] = '(c.title LIKE ? OR c.code LIKE ?)'; $p[] = "%$qs%"; $p[] = "%$qs%"; }
    if ($cat !== '') { $w[] = 'c.category_id=?'; $p[] = $cat; }
    if ($st !== '') { $w[] = 'c.status=?'; $p[] = $st; }
    $pg = paginate("SELECT c.*, k.name AS category, (SELECT COUNT(*) FROM batches b WHERE b.course_id=c.id) AS nb,
        (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE b.course_id=c.id AND e.status='active') AS ns
        FROM courses c LEFT JOIN categories k ON k.id=c.category_id WHERE " . implode(' AND ', $w) . ' ORDER BY c.id DESC', $p); ?>
<div class="page-head"><h1><?= e(t('Courses')) ?> <span class="pill"><?= $pg['total'] ?></span></h1><a class="btn primary" href="<?= url('courses', ['a' => 'new']) ?>">Add course</a></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="courses">
  <input name="q" value="<?= e($qs) ?>" type="search" placeholder="Search title or code">
  <select name="cat" onchange="this.form.submit()"><option value="">All categories</option><?php foreach ($cats as $k): ?><option value="<?= $k['id'] ?>" <?= sel($k['id'], $cat) ?>><?= e($k['name']) ?></option><?php endforeach; ?></select>
  <select name="status" onchange="this.form.submit()"><option value="">Any status</option><option value="published" <?= sel('published', $st) ?>>Published</option><option value="draft" <?= sel('draft', $st) ?>>Draft</option></select>
  <button class="btn">Search</button></form>
<section class="panel flush">
<?php if (!$pg['rows']): ?><p class="empty">No courses yet. <a href="<?= url('courses', ['a' => 'new']) ?>">Create your first course</a>.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Course</th><th>Category</th><th>Fee</th><th>Batches</th><th>Active students</th><th>Status</th></tr></thead>
<?php foreach ($pg['rows'] as $c): ?><tr><td><a href="<?= url('courses', ['a' => 'view', 'id' => $c['id']]) ?>"><?= e($c['title']) ?></a> <small class="muted"><?= e($c['code']) ?></small></td>
  <td><?= e($c['category'] ?: '—') ?></td><td><?= money($c['fee']) ?></td><td><?= (int)$c['nb'] ?></td><td><?= (int)$c['ns'] ?></td><td><?= badge($c['status']) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</section><?= pager($pg) ?>
<section class="panel"><h2>Categories</h2>
  <div class="chips"><?php foreach ($cats as $k): ?><span class="chip"><?= e($k['name']) ?><?= act_btn('delete_category', ['id' => $k['id']], '✕', 'Remove this category? Courses keep working without it.', 'ghost') ?></span><?php endforeach; ?></div>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="add_category"><input name="name" placeholder="New category" required><button class="btn">Add</button></form>
</section>
<?php endif;
view_end('Courses');
