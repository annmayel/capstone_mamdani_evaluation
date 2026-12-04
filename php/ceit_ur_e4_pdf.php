<?php
declare(strict_types=1);
require_once __DIR__.'/vendor/autoload.php';
/** Label automatic overflow without treating a continuation as a new official part. */
class E4StudentPdf extends FPDF {
 public string $sectionLabel='E4 record';
 private bool $continuation=false;
 public function AcceptPageBreak() { $this->continuation=true;return true; }
 public function Header() {
  if(!$this->continuation)return;
  $this->continuation=false;$this->SetFont('Arial','B',10);
  $this->MultiCell(0,6,$this->sectionLabel.' - CONTINUATION');$this->Ln(2);
 }
 public function Footer() {
  $this->SetY(-14);$this->SetFont('Arial','',8);
  $this->Cell(0,5,'Page '.$this->PageNo().' of {nb}',0,0,'C');
 }
 public function continuationPage(): void { $this->continuation=true;$this->AddPage(); }
 /** Match FPDF MultiCell wrapping for a selected font and column width. */
 public function wrappedLineCount(float $width,string $text): int {
  $cw=$this->CurrentFont['cw'];$limit=($width-2*$this->cMargin)*1000/$this->FontSize;
  $s=str_replace("\r",'', $text);$n=strlen($s);if($n>0&&$s[$n-1]==="\n")$n--;
  $sep=-1;$i=0;$j=0;$length=0;$lines=1;
  while($i<$n){$c=$s[$i];if($c==="\n"){$i++;$sep=-1;$j=$i;$length=0;$lines++;continue;}if($c===' ')$sep=$i;$length+=$cw[$c]??0;if($length>$limit){if($sep===-1){if($i===$j)$i++;}else{$i=$sep+1;}$sep=-1;$j=$i;$length=0;$lines++;}else{$i++;}}
  return $lines;
 }
 /** Return the same line breaks as FPDF's MultiCell, without drawing them. */
 public function wrappedLines(float $width,string $text): array {
  $cw=$this->CurrentFont['cw'];$limit=($width-2*$this->cMargin)*1000/$this->FontSize;
  $s=str_replace("\r",'', $text);$n=strlen($s);if($n>0&&$s[$n-1]==="\n")$n--;
  $sep=-1;$i=0;$j=0;$length=0;$lines=[];
  while($i<$n){$c=$s[$i];if($c==="\n"){$lines[]=substr($s,$j,$i-$j);$i++;$sep=-1;$j=$i;$length=0;continue;}if($c===' ')$sep=$i;$length+=$cw[$c]??0;if($length>$limit){if($sep===-1){if($i===$j)$i++;$lines[]=substr($s,$j,$i-$j);}else{$lines[]=substr($s,$j,$sep-$j);$i=$sep+1;}$sep=-1;$j=$i;$length=0;}else{$i++;}}
  $lines[]=substr($s,$j,$i-$j);return $lines;
 }
}
/** A five-page E4 record generated only after a released record was authorized. */
function ceit_ur_e4_pdf(array $record,array $gates,array $revisions): string {
 if(!class_exists('FPDF'))throw new RuntimeException('The PDF renderer is unavailable.');
 $pdf=new E4StudentPdf('P','mm','A4');$pdf->AliasNbPages();$pdf->SetAutoPageBreak(true,18);$pdf->SetTitle('CEIT-UR-E4 Panel Consolidated Verdict');
 $header=function(string $part)use($pdf,$record):void{$pdf->sectionLabel=$part;$pdf->SetFont('Arial','B',13);$pdf->Cell(0,8,'CEIT-UR-E4 - PANEL\'S CONSOLIDATED VERDICT',0,1,'C');$pdf->SetFont('Arial','',9);$pdf->MultiCell(0,6,$part.' | Project: '.(string)$record['title']);$pdf->Ln(3);};
 $row=function(string $label,string $value)use($pdf):void{
  $pdf->SetFont('Arial','',9);$lines=$pdf->wrappedLines(135,$value);$offset=0;$continued=false;
  do {
   $pdf->SetFont('Arial','B',9);$left=$pdf->wrappedLines(55,$label.($continued?' (cont.)':''));
   $available=(int)floor(($pdf->GetPageHeight()-18-$pdf->GetY())/7);
   if($available<count($left)||$available<1){$pdf->continuationPage();$available=(int)floor(($pdf->GetPageHeight()-18-$pdf->GetY())/7);}
   if($available<count($left)||$available<1)throw new RuntimeException('PDF row label exceeds a page.');
   $take=min($available,count($lines)-$offset);$height=max(count($left),$take)*7;$x=$pdf->GetX();$y=$pdf->GetY();
   $pdf->Rect($x,$y,55,$height);$pdf->Rect($x+55,$y,135,$height);
   foreach($left as $n=>$line){$pdf->SetXY($x,$y+$n*7);$pdf->Cell(55,7,$line,0);}
   $pdf->SetFont('Arial','',9);for($n=0;$n<$take;$n++){$pdf->SetXY($x+55,$y+$n*7);$pdf->Cell(135,7,$lines[$offset+$n],0);}
   $offset+=$take;$pdf->SetXY($x,$y+$height);if($offset<count($lines)){$continued=true;$pdf->continuationPage();}
  }while($offset<count($lines));
 };
 $revisionRow=function(string $code,string $description,string $due)use($pdf):void{
  $pdf->SetFont('Arial','',9);$lines=$pdf->wrappedLines(130,$description);$offset=0;$continued=false;
  do {
   $pdf->SetFont('Arial','B',9);$left=$pdf->wrappedLines(25,$code.($continued?' (cont.)':''));
   $pdf->SetFont('Arial','',9);$right=$pdf->wrappedLines(35,$due);
   $available=(int)floor(($pdf->GetPageHeight()-18-$pdf->GetY())/7);
   if($available<max(count($left),count($right),1)){$pdf->continuationPage();$available=(int)floor(($pdf->GetPageHeight()-18-$pdf->GetY())/7);}
   if($available<max(count($left),count($right),1))throw new RuntimeException('Revision reference or due date exceeds a page.');
   $take=min($available,count($lines)-$offset);$height=max(count($left),count($right),$take)*7;$x=$pdf->GetX();$y=$pdf->GetY();
   $pdf->Rect($x,$y,25,$height);$pdf->Rect($x+25,$y,130,$height);$pdf->Rect($x+155,$y,35,$height);
   $pdf->SetFont('Arial','B',9);foreach($left as $n=>$line){$pdf->SetXY($x,$y+$n*7);$pdf->Cell(25,7,$line,0);}
   $pdf->SetFont('Arial','',9);for($n=0;$n<$take;$n++){$pdf->SetXY($x+25,$y+$n*7);$pdf->Cell(130,7,$lines[$offset+$n],0);}
   foreach($right as $n=>$line){$pdf->SetXY($x+155,$y+$n*7);$pdf->Cell(35,7,$line,0);}
   $offset+=$take;$pdf->SetXY($x,$y+$height);if($offset<count($lines)){$continued=true;$pdf->continuationPage();}
  }while($offset<count($lines));
 };
 $revisionGrid=function(array $items)use($revisionRow):void{
  $revisionRow('Item Code','Revisions, comments, suggestions and recommendations','Due');
  foreach($items as $r){$classification=match($r['revision_type']??null){'required'=>'REQUIRED CORRECTION','optional'=>'OPTIONAL RECOMMENDATION',default=>'CLASSIFICATION NOT PROVIDED'};$revisionRow((string)$r['item_code'],$classification."\n".(string)$r['description'],(string)($r['due_date']??''));}
  if(!$items)$revisionRow('','','');
 };
 $pdf->AddPage();$header('Page 1 of 5 - Project and Gate Check');$row('Programme','');$row('Project title',(string)$record['title']);$row('Approved title, if changed','');$row('Proponents / adviser','');$row('Final submission',(string)($record['original_filename']??''));$row('Venue',(string)($record['venue']??''));$row('Actual hearing',(string)($record['actual_start_at']??'').' to '.(string)($record['actual_end_at']??''));foreach($gates as $g)$row('Gate check',(string)($g['label']??'')."\n".($g['is_confirmed']?'CONFIRMED: ':'NOT CONFIRMED: ').($g['evidence']??''));$row('Panel scoring','Individual evaluator details are not included in this student copy.');$row('Chairperson','');$row('Member','');$row('Member','');$row('Panel average',number_format((float)$record['calculated_score'],2).' / 100');$row('Final score',number_format((float)$record['final_score'],2).' / 100');
 $pdf->AddPage();$header('Page 2 of 5 - Final Verdict');$row('Official verdict',(string)$record['verdict_label']);$row('No Revision: 95-100','PASSED / APPROVED. E5 is marked NIL; complete remaining documentary and clearance requirements.');$row('Minor: 80-<95','PASSED / APPROVED. Comply with cited minor revisions before documents are routed.');$row('Major: 60-<80','PASSED / APPROVED. Comply with major revisions and certification on CEIT-UR-E5.');$row('REDEFENSE: 50-<60','Correct verified defects, obtain a fresh CEIT-UR-E2, and repeat the hearing.');$row('FAILED: below 50','Apply review, second-defense, and course rules before re-enrolment or a new topic.');$row('Part 4','Revisions, comments and recommendations');$pdf->sectionLabel='Part 4 Revisions and Recommendations';$revisionGrid(array_slice($revisions,0,5));
 $pdf->AddPage();$header('Page 3 of 5 - Part 4 Revisions and Recommendations');$revisionGrid(array_slice($revisions,5,10));
 $pdf->AddPage();$header('Page 4 of 5 - Part 4 Continuation');$revisionGrid(array_slice($revisions,15));$pdf->sectionLabel='Hearing Evidence and Deliberation Record';$row('Hearing record','Hearing Evidence and Deliberation Record');$row('Hearing summary',(string)($record['hearing_record']??''));$row('Pack version','');$row('Private session start / end','');$row('Adviser withdrawal / return','');$row('Recorder / minutes reference','');$row('Essential outcome / disposition','');$row('Criterion / claim','Evidence / version / check | Finding / action');$row('Record status','Private deliberation material is excluded from student copies.');
 $pdf->AddPage();$header('Page 5 of 5 - Individual Examination and Revision Routing');$row('Member / Q&A record','');$row('Part 4 item IDs / routing','');$row('Required / optional','');$row('Evidence / verifier / deadline','');$row('Routing / reasons','');$row('Essential-outcome departure','');$row('Part 5 - Signatures','');$row('Proponents names / signatures','');$row('Adviser / date','');$row('Panel Chairperson / date','');$row('Panel Member / date','');$row('Panel Member / date','');$row('Note','Typed name is not a verified signature.');$row('Released at',(string)($record['released_at']??''));$row('Document identifier','CEIT-UR-E4 / Project '.$record['project_id'].' / Final submission '.$record['final_submission_id']);
 return $pdf->Output('S');
}
