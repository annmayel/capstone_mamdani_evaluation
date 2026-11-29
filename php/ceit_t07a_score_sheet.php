<?php

declare(strict_types=1);

require_once __DIR__ . '/proposal_evaluation.php';

/** Build the five-page CEIT-T07A individual evaluator score sheet. */
function ceit_t07a_score_sheet_html(array $project, array $evaluation, string $panelMember): string
{
    $e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $criteria = proposal_criteria();
    $chapters = [];
    foreach ($criteria as $code => $criterion) $chapters[$criterion['chapter']][$code] = $criterion;
    $date = !empty($project['defense_date']) && strtotime((string) $project['defense_date']) !== false
        ? date('F j, Y', strtotime((string) $project['defense_date'])) : '';
    $adviser = trim((string) ($project['adviser_name'] ?? $project['adviser'] ?? ''));
    $total = ($evaluation['total_score'] ?? null) === null ? '' : number_format((float) $evaluation['total_score'], 2);
    $rows = static function (array $groups) use ($e, $evaluation): string {
        ob_start();
        foreach ($groups as $chapter => $items) {
            ?><tr class="chapter"><td colspan="5"><?= $e($chapter) ?></td></tr><?php
            foreach ($items as $code => $criterion) { ?>
<tr><td class="code"><?= $e($code) ?></td><td class="criterion"><?= $e($criterion['label']) ?></td><td><?= $e($criterion['description']) ?></td><td class="score"><?= $e($evaluation[$criterion['key']] ?? '') ?></td><td class="points"><?= $e($criterion['maximum']) ?></td></tr>
<?php       }
        }
        return (string) ob_get_clean();
    };
    $header = static function () use ($e): string {
        return '<div class="masthead"><img src="' . $e(__DIR__ . '/../images_bgnd/CSUCC LOGO.png') . '" alt="University logo"><div><strong>CAGAYAN STATE UNIVERSITY</strong><span>Carig Campus - College of Engineering and Information Technology</span><span>Tuguegarao City, Cagayan</span></div><small>CEIT-T07A<br>Revision 0</small></div>';
    };
    $tableHead = '<table class="rubric"><thead><tr><th>Code</th><th>Criteria</th><th>Description</th><th>Score</th><th>Points</th></tr></thead><tbody>';
    $footer = static fn(int $page): string => '<div class="footer">CEIT-T07A - Thesis/Capstone Proposal Hearing Evaluation Rubric and Score Sheet - Page ' . $page . ' of 5</div>';
    ob_start(); ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
@page{margin:12mm 11mm}.sheet{page-break-after:always;min-height:270mm;position:relative}.sheet:last-child{page-break-after:auto}*{box-sizing:border-box}body{margin:0;color:#000;font:8.25pt/1.18 Arial,Helvetica,sans-serif}.masthead{display:flex;align-items:center;gap:8px;border-bottom:1px solid #000;padding-bottom:4px;margin-bottom:5px}.masthead img{height:42px;width:auto}.masthead div{flex:1;text-align:center}.masthead strong,.masthead span{display:block}.masthead strong{font-size:10pt}.masthead small{text-align:right;font-size:7pt}h1{font-size:12pt;text-align:center;margin:5px 0 0}h2{font-size:10pt;text-align:center;margin:1px 0 6px}p{margin:3px 0}table{border-collapse:collapse;width:100%}th,td{border:1px solid #000;padding:3px;vertical-align:top}.project th{background:#eee;text-align:left;width:18%}.section,.chapter td{background:#d9e2f3;border:1px solid #000;font-weight:bold;padding:4px;margin-top:6px}.chapter td{background:#f2f2f2}.rubric th{background:#eee;text-align:center}.rubric .code{width:10%;font-weight:bold;text-align:center}.rubric .criterion{width:20%;font-weight:bold}.rubric td:nth-child(3){width:51%}.rubric .score{width:9%;font-size:10pt;font-weight:bold;text-align:center;vertical-align:middle}.rubric .points{width:10%;text-align:center;vertical-align:middle}.total td{font-size:10pt;font-weight:bold}.verdict td{height:28px}.blank{height:47mm;border:1px solid #000;padding:4px}.blank.medium{height:30mm}.signature{margin:18mm 0 0 auto;border-top:1px solid #000;padding-top:3px;text-align:center;width:45%}.footer{bottom:0;font-size:7pt;left:0;position:absolute;right:0;text-align:center}.instruction{font-size:8pt;font-style:italic}
</style></head><body>
<section class="sheet"><?= $header() ?><h1>THESIS/CAPSTONE PROPOSAL HEARING</h1><h2>Evaluation Rubric and Score Sheet</h2><table class="project"><tr><th>Program</th><td>BSIT</td><th>Date and Time</th><td><?= $e($date) ?></td></tr><tr><th>Thesis/Capstone Title</th><td colspan="3"><?= $e($project['title'] ?? '') ?></td></tr><tr><th>Member(s) / Presenter(s)</th><td colspan="3"><?= nl2br($e($project['members'] ?? '')) ?></td></tr><tr><th>Adviser</th><td><?= $e($adviser) ?></td><th>Panel Member</th><td><?= $e($panelMember) ?></td></tr></table><div class="section">PART 1. GRADING RUBRIC</div><p class="instruction">Rate each criterion using the score column. Enter only the score earned, up to the point allocation shown.</p><?= $tableHead . $rows(array_slice($chapters, 0, 1, true)) ?></tbody></table><?= $footer(1) ?></section>
<section class="sheet"><?= $header() ?><div class="section">PART 1. GRADING RUBRIC (CONTINUED)</div><?= $tableHead . $rows(array_slice($chapters, 1, 1, true)) ?></tbody></table><?= $footer(2) ?></section>
<section class="sheet"><?= $header() ?><div class="section">PART 1. GRADING RUBRIC (CONTINUED)</div><?= $tableHead . $rows(array_slice($chapters, 2, null, true)) ?><tr class="total"><td colspan="3">TOTAL SCORE</td><td colspan="2" class="score"><?= $e($total) ?> / 100</td></tr></tbody></table><div class="section">PART 2. FINAL SCORE AND VERDICT</div><table class="verdict"><tr><th>Final Score</th><td><?= $e($total) ?> / 100</td></tr><tr><th>Verdict</th><td></td></tr></table><p class="instruction">Final verdict is completed through the Chairperson's consolidated evaluation workflow. This individual score sheet retains only the evaluator's own scores.</p><?= $footer(3) ?></section>
<section class="sheet"><?= $header() ?><div class="section">PART 3. REVISIONS / COMMENTS</div><p>Comments and Suggestions:</p><div class="blank"><?= nl2br($e($evaluation['overall_comments'] ?? '')) ?></div><p>Suggestions / Recommendations:</p><div class="blank medium"><?= nl2br($e($evaluation['recommendations'] ?? '')) ?></div><?= $footer(4) ?></section>
<section class="sheet"><?= $header() ?><div class="section">PART 3. REVISIONS / COMMENTS (CONTINUED)</div><p>Required Revisions:</p><div class="blank"><?= nl2br($e($evaluation['required_revisions'] ?? '')) ?></div><p>Other Suggestions / Recommendations:</p><div class="blank medium"></div><div class="signature"><?= $e($panelMember) ?><br><strong>Panel Member's Signature</strong></div><?= $footer(5) ?></section>
</body></html>
<?php return (string) ob_get_clean();
}
