<?php
/** Serves an applicant's resume to logged-in admins only (uploads/resumes is blocked from direct access). */
require_once __DIR__ . '/includes/functions.php';
require_admin();
$st = $pdo->prepare('SELECT resume, full_name FROM applicant WHERE app_id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
[$file, $name] = $st->fetch(PDO::FETCH_NUM) ?: [null, null];
if (!$file || basename($file) !== $file || !is_file(RESUME_DIR . $file)) { http_response_code(404); exit('Resume not found.'); }
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $name) . '_resume.pdf"');
header('X-Content-Type-Options: nosniff');
readfile(RESUME_DIR . $file);
