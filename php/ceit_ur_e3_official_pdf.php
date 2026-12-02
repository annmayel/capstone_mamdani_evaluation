<?php
declare(strict_types=1);

require_once __DIR__ . '/e3.php';
require_once __DIR__ . '/fuzzy_engine.php';
require_once __DIR__ . '/vendor/autoload.php';

class E3OfficialPdf extends setasign\Fpdi\Tfpdf\Fpdi
{
    public ?array $continuationHeader = null;

    public function Header(): void
    {
        if ($this->continuationHeader === null) return;
        [$code,$project,$evaluator] = $this->continuationHeader;
        $this->SetFont('DejaVu', 'B', 10);
        $this->SetXY(50, 45);
        $this->Cell(496, 14, 'CEIT-UR-E3 feedback continuation - ' . $code, 0, 1);
        $this->SetFont('DejaVu', '', 9);
        $this->SetX(50); $this->Cell(496, 13, 'Project: ' . $project, 0, 1);
        $this->SetX(50); $this->Cell(496, 13, 'Evaluator: ' . $evaluator, 0, 1);
        $this->SetY(95);
    }

    public function Footer(): void
    {
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(100, 100, 100);
        $this->SetXY(253, 801);
        $this->Cell(90, 10, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }
}

/** Render the four official pages from a previously authorized submitted record. */
function ceit_ur_e3_official_pdf(array $record, array $comments): string
{
    $criteria = e3_criteria();
    $input = [];
    foreach ($criteria as $criterion) $input[$criterion['key']] = (string) ($record[$criterion['key']] ?? '');
    $validation = e3_validate_scores($input);
    if ($validation['errors'] || !isset($record['total_score']) || abs($validation['total'] - (float)$record['total_score']) > 0.005) {
        throw new RuntimeException('Submitted E3 scores are incomplete or inconsistent.');
    }
    foreach ($comments as $code => $text) {
        if (!isset($criteria[$code]) || !is_string($text)) throw new InvalidArgumentException('Invalid E3 comment mapping.');
    }
    $template = __DIR__ . '/../resources/templates/ceit-ur-e3-official-footerless.pdf';
    if (!is_file($template) || hash_file('sha256', $template) !== '23014a67870c3d6e7311d74ff126852cf4dc567415b156cb70b595b48ee19d8d') {
        throw new RuntimeException('The verified E3 PDF template is unavailable.');
    }
    $pdf = new E3OfficialPdf('P', 'pt');
    if ($pdf->setSourceFile($template) !== 4) throw new RuntimeException('Unexpected E3 PDF page count.');
    $pdf->AliasNbPages();
    $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
    $pdf->AddFont('DejaVu', 'B', 'DejaVuSans-Bold.ttf', true);
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(50, 45, 50);
    $encode = static function (string $text): string {
        if (!mb_check_encoding($text, 'UTF-8')) throw new RuntimeException('Invalid feedback encoding.');
        return $text;
    };
    $draw = static function (float $x, float $y, string $text, float $maxWidth = 0) use ($pdf, $encode): void {
        $encoded = $encode($text);
        if (strpbrk($encoded, "\r\n") !== false || ($maxWidth > 0 && $pdf->GetStringWidth($encoded) > $maxWidth)) {
            throw new RuntimeException('A submitted E3 field does not fit its template cell.');
        }
        $pdf->Text($x, $y, $encoded);
    };
    $scoreRows = [
        1 => ['FR1.1'=>491,'FR1.2'=>526,'FR1.3'=>555,'FR1.4'=>583,'ARC2.1'=>635,'ARC2.2'=>663,'ARC2.3'=>695,'DP3.1'=>754],
        2 => ['DP3.2'=>118,'PMD4.1'=>191,'PMD4.2'=>219,'PMD4.3'=>251],
    ];
    $overflow = [];
    $items = [];
    foreach ($criteria as $code => $_) if (($comments[$code] ?? '') !== '') $items[] = [$code, $comments[$code]];
    foreach (['remarks'=>'General remarks','revisions'=>'Legacy feedback - unmapped'] as $key=>$label) {
        if ((string)($record[$key] ?? '') !== '') $items[] = [$label, (string)$record[$key]];
    }
    $slots = [[2,676,722],[3,103,163],[3,164,215],[3,216,242],[3,255,289],[3,290,342],[3,343,394],[3,395,447],[3,448,500],[3,501,553],[3,554,606],[3,607,659],[3,660,712]];
    $slotsByPage = [2=>[],3=>[]];
    foreach ($items as $index=>$item) {
        if (!isset($slots[$index])) { $overflow[] = $item; continue; }
        [$page,$top,$bottom] = $slots[$index];
        $slotsByPage[$page][] = [$top,$bottom,$item[0],$item[1]];
    }
    $stage = e3_stage_verdict_from_score($validation['total']);
    $individualVerdict = e3_verdict((float)$validation['total']);
    for ($page=1; $page<=4; ++$page) {
        $id = $pdf->importPage($page); $size = $pdf->getTemplateSize($id);
        $pdf->AddPage($size['orientation'], [$size['width'],$size['height']]); $pdf->useTemplate($id);
        $pdf->SetFont('DejaVu','',8);
        foreach ($scoreRows[$page] ?? [] as $code=>$y) $draw(489,$y,(string)$record[$criteria[$code]['key']],45);
        if ($page===1) {
            $date = trim((string)($record['defense_date'] ?? '') . ' ' . (string)($record['defense_time'] ?? ''));
            foreach ([[225,215,$date],[225,245,(string)($record['title']??'')],[225,278,(string)($record['members']??'')],[225,302,(string)($record['adviser_name']??$record['adviser']??'')],[225,321,(string)($record['evaluator_name']??'')]] as [$x,$y,$value]) $draw($x,$y,$value,305);
        }
        if ($page===2) {
            $draw(490,279,number_format($validation['total'],2,'.',''),45);
            $draw(240,330,number_format($validation['total'],2,'.',''),45);
            $verdictRows = [
                'PASSED / APPROVED (No Revision)' => 400.8,
                'PASSED / APPROVED (Minor Revision)' => 438.8,
                'PASSED / APPROVED (Major Revision)' => 478.6,
                'REDEFENSE' => 527.1,
                'FAILED' => 573.4,
            ];
            $top = $verdictRows[$individualVerdict['label']];
            $pdf->SetLineWidth(0.7);$pdf->Line(63.5,$top+2,70.5,$top+9);$pdf->Line(70.5,$top+2,63.5,$top+9);
        }
        if ($page===4) {
            $draw(58,170,'Evaluator raw rubric score: '.number_format($validation['total'],2,'.','').' / 100',470);
            $draw(58,182,'Mamdani fuzzy output: '.number_format((float)$stage['fuzzy']['defuzz'],2,'.','').' / 100',470);
            $draw(58,194,'Mamdani recommendation: '.$stage['label'],470);
            $draw(58,206,'Evaluator score-band verdict: '.$individualVerdict['label'].' ('.$individualVerdict['range'].')',470);
            $draw(58,218,'IT Chairperson official panel verdict: '.(string)($record['published_official_verdict']??'Pending confirmation'),470);
            $subtotals=[];foreach($criteria as $criterion){$category=$criterion['category'];$subtotals[$category]=($subtotals[$category]??0)+(float)$validation['scores'][$criterion['key']];}
            $y=240;foreach($subtotals as $category=>$subtotal){$draw(58,$y,$category.': '.number_format($subtotal,2,'.',''),470);$y+=13;}
        }
        foreach ($slotsByPage[$page] ?? [] as [$top,$bottom,$code,$comment]) {
            if ($pdf->GetStringWidth($encode($code))>62) {
                $draw(61,$top+12,$code==='General remarks'?'Remarks':'Unmapped',62);
                $draw(130,$top+12,'See feedback continuation after page 4.',400);
                $overflow[]=[$code,$comment];
                continue;
            }
            $draw(61,$top+12,$code,62);
            $encoded=$encode($comment);
            // Only place content in the fixed row if it can be preserved as a single line.
            if (strpbrk($encoded,"\r\n")!==false || $pdf->GetStringWidth($encoded)>400) {
                $draw(130,$top+12,'See feedback continuation after page 4.',400);
                $overflow[]=[$code,$comment];
            } else $draw(130,$top+12,$comment,400);
        }
    }
    if ($overflow) {
        $pdf->SetAutoPageBreak(true,42);
        foreach ($overflow as [$code,$comment]) {
            $pdf->continuationHeader=[$encode($code),$encode((string)($record['title']??'')),$encode((string)($record['evaluator_name']??''))];
            $pdf->AddPage('P', [596,842]);
            $pdf->SetFont('DejaVu','',9);
            $pdf->MultiCell(496,13,$encode($comment));
        }
    }
    return $pdf->Output('S');
}
