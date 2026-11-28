<div class="page-head"><h1><?= e(t('Assessments')) ?></h1></div>
<div class="tabs"><?php foreach (['quizzes' => 'Quizzes', 'assignments' => 'Assignments', 'exams' => 'Exams', 'gradebook' => 'Gradebook'] as $k => $l): ?>
  <a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= url('assessments', ['t' => $k, 'course' => $cid ?: null]) ?>"><?= $l ?></a><?php endforeach; ?></div>
