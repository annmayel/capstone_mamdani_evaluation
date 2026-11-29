<?php
require_once __DIR__ . '/../php/ceit_t07a_template.php';
$path = tempnam(sys_get_temp_dir(), 'ceit-test-');
try {
    $record = ['title'=>'Unique Project', 'members'=>'Member A', 'adviser'=>'Adviser A', 'evaluator_name'=>'Evaluator A', 'defense_date'=>'2026-12-01', 'total_score'=>'87.50', 'recommendations'=>'Unique recommendation'];
    $number = 1;
    foreach (proposal_criteria() as $item) $record[$item['key']] = (string)$number++;
    ceit_t07a_populate_docx(__DIR__ . '/../resources/templates/ceit-t07a.docx', $path, $record);
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Cannot open populated template.');
    $xml = $zip->getFromName('word/document.xml'); $footer = $zip->getFromName('word/footer1.xml'); $zip->close();
    $dom = new DOMDocument(); $dom->loadXML($xml, LIBXML_NONET);
    $xp = new DOMXPath($dom); $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if ($xp->query('/w:document/w:body/w:p[w:r/w:t[contains(., "THESIS/CAPSTONE PROPOSAL HEARING")]]/w:pPr/w:jc[@w:val="center"]')->length !== 1) throw new RuntimeException('Title alignment missing.');
    if ($xp->query('/w:document/w:body/w:p/w:r[w:t[contains(., "COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY")]][w:rPr/w:sz[@w:val="18"] and w:rPr/w:szCs[@w:val="18"]]')->length !== 4) throw new RuntimeException('College heading font size missing.');
    if ($xp->query('/w:document/w:body/w:tbl[2]/w:tr[5]/w:trPr/w:cantSplit')->length !== 1 || $xp->query('/w:document/w:body/w:tbl[3]/w:tr[8]/w:trPr/w:cantSplit')->length !== 0) throw new RuntimeException('Rubric row pagination incorrect.');
    if ($xp->query('/w:document/w:body/w:tbl[4]/w:tr[position()>1][not(w:trPr/w:cantSplit)] | /w:document/w:body/w:tbl[5]/w:tr[not(w:trPr/w:cantSplit)]')->length !== 0) throw new RuntimeException('Feedback row may split.');
    if ($xp->query('/w:document/w:body/w:tbl[4]/w:tr[1]/w:tc/w:p[not(w:pPr/w:keepNext)]')->length !== 0) throw new RuntimeException('Feedback header can become isolated.');
    $itemHeader = $xp->query('/w:document/w:body/w:tbl[4]/w:tr[1]/w:tc[1]')->item(0);
    if (!$itemHeader || $itemHeader->textContent !== 'Item Code' || $xp->query('./w:p/w:pPr/w:ind | ./w:p//w:br', $itemHeader)->length !== 0 || $xp->query('./w:tcPr/w:tcW[@w:w="860"]', $itemHeader)->length !== 1 || $xp->query('./w:p/w:r/w:rPr/w:sz[@w:val="14"]', $itemHeader)->length !== 1) throw new RuntimeException('Item Code header formatting is incorrect.');
    if ($xp->query('/w:document/w:body/w:tbl[5]/w:tr[last()]/w:tc/w:p[last()][not(w:pPr/w:keepNext)]')->length !== 0 || $xp->query('/w:document/w:body/w:p[w:r/w:t[contains(., "Panel’s Signature")]]/preceding-sibling::w:p[1]/w:pPr/w:keepNext')->length !== 1) throw new RuntimeException('Signature line is not kept with preceding content.');
    $footerDom = new DOMDocument(); $footerDom->loadXML($footer, LIBXML_NONET); $footerXp = new DOMXPath($footerDom); $footerXp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if ($footerXp->query('//w:p[w:r/w:t[contains(., "Thesis and Capstone Proposal Hearing")]]/w:pPr/w:ind[@w:left="3600"]')->length !== 1) throw new RuntimeException('Footer text offset missing.');
    foreach (['Unique Project','Member A','Adviser A','Evaluator A','87.50','Unique recommendation','[X] PASSED/APPROVED (Minor Revision)'] as $expected) {
        if (!str_contains($dom->textContent, $expected)) throw new RuntimeException('Missing: ' . $expected);
    }
    $map = ['pfo1_1'=>[3,3], 'pfo1_2'=>[4,3], 'lts2_2'=>[1,3], 'lts2_3'=>[2,3], 'msa3_1'=>[4,3], 'msa3_2'=>[5,3], 'msa3_3'=>[6,3], 'ppr4_1'=>[8,3], 'ppr4_2'=>[9,3]];
    foreach ($map as $key=>$position) {
        $table = str_starts_with($key, 'pfo') ? 2 : 3;
        $value = $xp->query('/w:document/w:body/w:tbl['.$table.']/w:tr['.$position[0].']/w:tc['.$position[1].']')->item(0)->textContent;
        if ($value !== $record[$key]) throw new RuntimeException('Wrong cell for ' . $key);
    }
    $shared = $xp->query('/w:document/w:body/w:tbl[2]/w:tr[5]/w:tc[2]/w:p');
    if ($shared->length !== 3 || $shared->item(0)->textContent !== $record['pfo1_3'] || $shared->item(2)->textContent !== $record['lts2_1']) throw new RuntimeException('Shared score cell mapping failed.');
    $expected = [];
    foreach (proposal_criteria() as $code => $criterion) {
        $comment = $code . ' ' . str_repeat('Detailed feedback ', 20) . 'END-' . $code;
        $record[$criterion['comment_key']] = $comment;
        $expected[] = $comment;
    }
    $record['recommendations'] = "First recommendation\nSecond recommendation";
    ceit_t07a_populate_docx(__DIR__ . '/../resources/templates/ceit-t07a.docx', $path, $record);
    $zip = new ZipArchive(); $zip->open($path); $xml = $zip->getFromName('word/document.xml'); $zip->close();
    $dom->loadXML($xml, LIBXML_NONET);
    foreach ($expected as $comment) {
        if (!str_contains($dom->textContent, $comment)) throw new RuntimeException('Long criterion feedback was lost.');
    }
    foreach (['Feedback continuation', 'First recommendation', 'Second recommendation'] as $value) {
        if (!str_contains($dom->textContent, $value)) throw new RuntimeException('Continuation content missing: ' . $value);
    }
    $xp = new DOMXPath($dom); $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if ($xp->query('/w:document/w:body/w:tbl[6]/w:tr[1]/w:trPr/w:tblHeader')->length !== 1) throw new RuntimeException('Continuation heading is not marked to repeat.');
    $scores = ['pfo1_1'=>9,'pfo1_2'=>9,'pfo1_3'=>7,'lts2_1'=>9,'lts2_2'=>4.5,'lts2_3'=>4,'msa3_1'=>9,'msa3_2'=>19,'msa3_3'=>9,'ppr4_1'=>4,'ppr4_2'=>4];
    $validation = proposal_validate_scores($scores, true);
    if ($validation['errors'] || $validation['total'] !== 87.5) throw new RuntimeException('Synthetic evaluation total is incorrect.');
    $record = array_merge($record, $scores, ['total_score'=>$validation['total']]);
    ceit_t07a_populate_docx(__DIR__ . '/../resources/templates/ceit-t07a.docx', $path, $record);
    $zip = new ZipArchive(); $zip->open($path); $xml = $zip->getFromName('word/document.xml'); $zip->close();
    $dom->loadXML($xml, LIBXML_NONET);
    $xp = new DOMXPath($dom); $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    if (trim($xp->query('/w:document/w:body/w:tbl[3]/w:tr[10]/w:tc[2]')->item(0)->textContent) !== '87.5' || !str_contains($dom->textContent, 'Final Calculated Score: 87.5 / 100')) throw new RuntimeException('Saved evaluator total not populated correctly.');
    echo "ceit_t07a_template: ok\n";
} finally { unlink($path); }
