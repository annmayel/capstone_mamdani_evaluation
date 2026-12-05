<?php

$root = dirname(__DIR__);
$dashboard = (string) file_get_contents($root . '/dean/dashboard.php');
$e3Page = (string) file_get_contents($root . '/dean/e3_verdict.php');

foreach ([
    'href="#e3-evaluations" onclick="return showSection(\'e3-evaluations\')"',
    'id="section-e3-evaluations"',
    'src="e3_verdict.php?embedded=1"',
    'id="e3-verdict-frame"',
    'function resizeE3VerdictFrame()',
    'frameDocument.documentElement.scrollHeight',
] as $marker) {
    if (!str_contains($dashboard, $marker)) {
        throw new RuntimeException('Chairperson dashboard E3 tab integration is missing: ' . $marker);
    }
}

foreach ([
    '$isEmbedded = ($_GET[\'embedded\'] ?? $_POST[\'embedded\'] ?? \'\') === \'1\';',
    'if (!$isEmbedded): ?><a class="btn ghost evaluation-back"',
    '<input type="hidden" name="embedded" value="1">',
    'e3_verdict.php?project_id=<?=esc($row[\'id\'])?><?=$isEmbedded ? \'&amp;embedded=1\' : \'\'?>',
    '($isEmbedded ? \'&embedded=1\' : \'\')',
    'e3_verdict.php<?=$isEmbedded ? \'?embedded=1\' : \'\'?>',
] as $marker) {
    if (!str_contains($e3Page, $marker)) {
        throw new RuntimeException('Embedded E3 navigation state is not preserved: ' . $marker);
    }
}

echo "e3_dashboard_navigation: ok\n";
