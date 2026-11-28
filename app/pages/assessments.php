<?php
$t = get('t', 'quizzes');
if (!in_array($t, ['quizzes', 'quiz', 'take', 'attempt', 'assignments', 'assignment', 'exams', 'exam', 'gradebook'], true)) $t = 'quizzes';
$tab = ['quizzes' => 'quizzes', 'quiz' => 'quizzes', 'take' => 'quizzes', 'attempt' => 'quizzes', 'assignments' => 'assignments', 'assignment' => 'assignments', 'exams' => 'exams', 'exam' => 'exams', 'gradebook' => 'gradebook'][$t];
$courses = rows('SELECT id, title FROM courses ORDER BY title');
$cid = (int)get('course');

// quiz taking / bare pages handle their own output before the layout
require __DIR__ . '/assess/' . ['quizzes' => 'quiz', 'quiz' => 'quiz', 'take' => 'quiz', 'attempt' => 'quiz', 'assignments' => 'assignment', 'assignment' => 'assignment', 'exams' => 'exam', 'exam' => 'exam', 'gradebook' => 'grade'][$t] . '.php';
