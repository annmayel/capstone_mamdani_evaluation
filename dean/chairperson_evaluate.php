<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/chairperson_evaluation.php';
require_once __DIR__ . '/../php/fuzzy_engine.php';
require_once __DIR__ . '/auth.php';
require_dean_access();

$chairpersonId = (int) ($_SESSION['user']['id'] ?? 0);
$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$submissionId = (int) ($_GET['final_submission_id'] ?? $_POST['final_submission_id'] ?? 0);

$projectStmt = $pdo->prepare('SELECT * FROM projects WHERE id=? LIMIT 1');
$projectStmt->execute([$projectId]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC);
$submissionStmt = $pdo->prepare("SELECT * FROM student_submissions WHERE id=? AND project_id=? AND stage='final' LIMIT 1");
$submissionStmt->execute([$submissionId, $projectId]);
$submission = $submissionStmt->fetch(PDO::FETCH_ASSOC);
$appointment = chairperson_appointment($pdo, $projectId, $submissionId, $chairpersonId);
if (!$project || !$submission || !$appointment) {
    http_response_code(403);
    exit('Only the active appointed Chairperson may evaluate this Final Hearing submission.');
}

$errors = [];
$success = '';
$existing = chairperson_evaluation($pdo, $projectId, $submissionId, $chairpersonId);
$locked = ($existing['status'] ?? '') === 'submitted';
$form = $existing ?: [];
$comments = [];
foreach (array_keys(e3_criteria()) as $code) $comments[$code] = '';
if ($existing) {
    $commentStmt = $pdo->prepare('SELECT item_code,comment FROM chairperson_evaluation_comments WHERE evaluation_id=? AND chairperson_id=?');
    $commentStmt->execute([(int)$existing['id'], $chairpersonId]);
    foreach ($commentStmt->fetchAll(PDO::FETCH_ASSOC) as $comment) {
        $comments[(string)$comment['item_code']] = (string)($comment['comment'] ?? '');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session could not be verified.';
    } elseif ($locked) {
        $errors[] = 'This Chairperson evaluation has already been submitted.';
    } else {
        $scores = [];
        foreach (e3_criteria() as $code => $criterion) {
            $key = $criterion['key'];
            $raw = trim((string)($_POST[$key] ?? ''));
            $form[$key] = $raw;
            $scores[$key] = $raw;
            $comments[$code] = trim((string)($_POST['comment_'.$key] ?? ''));
        }
        $validation = e3_validate_scores($scores, ($_POST['action'] ?? 'draft') === 'submit');
        $errors = array_merge($errors, $validation['errors']);
        $form['remarks'] = trim((string)($_POST['remarks'] ?? ''));
        $form['revisions'] = trim((string)($_POST['revisions'] ?? ''));
        $form['suggestions'] = trim((string)($_POST['suggestions'] ?? ''));
        $form['recommendations'] = trim((string)($_POST['recommendations'] ?? ''));
        if (!in_array(($_POST['action'] ?? 'draft'), ['draft','submit'], true)) $errors[] = 'Invalid evaluation action.';
        if (!$errors) {
            try {
                $submit = ($_POST['action'] ?? '') === 'submit';
                chairperson_save_evaluation(
                    $pdo, $projectId, $submissionId, $chairpersonId,
                    $validation['scores'], $validation['total'], $comments,
                    $form['remarks'] ?: null, $form['revisions'] ?: null,
                    $form['suggestions'] ?: null, $form['recommendations'] ?: null,
                    $submit
                );
                $success = $submit ? 'Chairperson evaluation submitted.' : 'Chairperson evaluation draft saved.';
                header('Location: chairperson_evaluate.php?project_id='.$projectId.'&final_submission_id='.$submissionId.'&saved=1');
                exit;
            } catch (Throwable $error) {
                error_log('[chairperson evaluation] '.$error->getMessage());
                $errors[] = 'The Chairperson evaluation could not be saved.';
            }
        }
    }
}
if (isset($_GET['saved'])) $success = 'Chairperson evaluation saved.';
$existing = chairperson_evaluation($pdo, $projectId, $submissionId, $chairpersonId);
$locked = ($existing['status'] ?? '') === 'submitted';
$form = $existing ?: $form;
$fieldValue = static function(string $key) use ($form): string {
    return array_key_exists($key,$form) && $form[$key] !== null ? (string)$form[$key] : '';
};
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Chairperson Final Hearing Evaluation</title>
<link rel="stylesheet" href="../assets/style.css"><link rel="stylesheet" href="../evaluator/evaluator-e3.css"><link rel="stylesheet" href="../evaluator/evaluator-e3-workspace.css"></head>
<body class="evaluator-content-page"><div class="dashboard-layout evaluator-layout"><main class="main-content e3-main proposal-evaluation-main e3-workspace">
<a class="selection-back" href="assign_evaluators.php?stage=final&amp;project_id=<?=esc($projectId)?>&amp;final_submission_id=<?=esc($submissionId)?>">&larr; Back to Panel Assignment</a>
<header class="main-header e3-header"><div class="main-header-text"><span class="page-eyebrow">Independent Chairperson evaluation · CEIT-UR-E3</span><h1>Final Hearing Evaluation</h1><p><?=esc($project['title'])?> · <?=esc($submission['original_filename'] ?? 'Final submission')?></p></div></header>
<?php if($success):?><div class="e3-alert success"><?=esc($success)?></div><?php endif;?>
<?php if($errors):?><div class="e3-alert error"><strong>Please review:</strong><ul><?php foreach(array_unique($errors) as $error):?><li><?=esc($error)?></li><?php endforeach;?></ul></div><?php endif;?>
<form method="post" class="rubric-form proposal-scoring-form">
<input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
<input type="hidden" name="project_id" value="<?=esc($projectId)?>">
<input type="hidden" name="final_submission_id" value="<?=esc($submissionId)?>">
<section class="proposal-rubric-card"><div class="proposal-section-heading"><h2>Official CEIT-UR-E3 scoring rubric</h2></div>
<?php foreach(e3_criteria() as $code=>$criterion): ?>
<div class="proposal-criterion-row">
<div class="proposal-criterion-name"><strong><?=esc($code.' · '.$criterion['label'])?></strong></div>
<p class="proposal-criterion-description"><?=esc($criterion['description'])?></p>
<label>Score <input type="number" name="<?=esc($criterion['key'])?>" min="0" max="<?=esc($criterion['maximum'])?>" step="0.01" required value="<?=esc($fieldValue($criterion['key']))?>" <?=$locked?'disabled':''?>></label>
<span>/ <?=esc($criterion['maximum'])?></span>
<label>Comments<textarea name="comment_<?=esc($criterion['key'])?>" rows="2" <?=$locked?'disabled':''?>><?=esc($comments[$code])?></textarea></label>
</div>
<?php endforeach;?>
</section>
<section class="proposal-comments-card">
<label>Revisions<textarea name="revisions" rows="4" <?=$locked?'disabled':''?>><?=esc($fieldValue('revisions'))?></textarea></label>
<label>Suggestions<textarea name="suggestions" rows="4" <?=$locked?'disabled':''?>><?=esc($fieldValue('suggestions'))?></textarea></label>
<label>Recommendations<textarea name="recommendations" rows="4" <?=$locked?'disabled':''?>><?=esc($fieldValue('recommendations'))?></textarea></label>
<label>Remarks / overall comments<textarea name="remarks" rows="5" <?=$locked?'disabled':''?>><?=esc($fieldValue('remarks'))?></textarea></label>
<div class="proposal-form-actions">
<?php if(!$locked):?><button class="e3-btn secondary" type="submit" name="action" value="draft">Save Draft</button><button class="e3-btn primary" type="submit" name="action" value="submit" onclick="return confirm('Submit this independent Chairperson evaluation? It cannot be changed after submission.');">Submit Evaluation</button><?php else:?><strong class="e3-locked-message">Evaluation submitted</strong><?php endif;?>
</div></section>
</form>
</main></div></body></html>
