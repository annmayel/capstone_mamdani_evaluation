<?php
declare(strict_types=1);
require_once __DIR__ . '/e3.php';
require_once __DIR__ . '/fuzzy_engine.php';

/** Populate the official individual E3 document without altering the source. */
function ceit_ur_e3_populate_docx(string $source, string $destination, array $record, array $comments): void
{
    $criteria=e3_criteria();
    foreach($comments as $code=>$text) if(!is_string($code)||!isset($criteria[$code])||!is_string($text)) throw new InvalidArgumentException('Invalid criterion comment.');
    $input=[];foreach($criteria as $criterion)$input[$criterion['key']]=isset($record[$criterion['key']])?(string)$record[$criterion['key']]:'';
    $validation=e3_validate_scores($input);
    if($validation['errors'] || !isset($record['total_score']) || abs($validation['total']-(float)$record['total_score'])>0.005) throw new RuntimeException('Submitted scores are incomplete or inconsistent.');
    if(!copy($source,$destination)) throw new RuntimeException('Unable to copy E3 template.');
    $zip=new ZipArchive();if($zip->open($destination)!==true)throw new RuntimeException('Unable to open E3 template.');
    try {
        $xml=$zip->getFromName('word/document.xml');$dom=new DOMDocument();
        if($xml===false||!$dom->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Invalid E3 document XML.');
        $xp=new DOMXPath($dom);$ns='http://schemas.openxmlformats.org/wordprocessingml/2006/main';$xp->registerNamespace('w',$ns);
        $tables=$xp->query('/w:document/w:body/w:tbl');if($tables->length!==7)throw new RuntimeException('Unexpected E3 table structure.');
        $cell=static function(int $table,int $row,int $column)use($xp,$tables):DOMElement{$node=$xp->query('./w:tr['.($row+1).']/w:tc['.($column+1).']',$tables->item($table))->item(0);if(!$node instanceof DOMElement)throw new RuntimeException('Missing E3 template cell.');return $node;};
        $write=static function(DOMElement $target,string $value)use($xp,$dom,$ns):void{
            $p=$xp->query('./w:p[1]',$target)->item(0);if(!$p)throw new RuntimeException('Missing E3 paragraph.');
            $first=$xp->query('./w:r[1]',$p)->item(0);$style=$first?$xp->query('./w:rPr',$first)->item(0):null;
            foreach(iterator_to_array($xp->query('./w:r',$p)) as $r)$p->removeChild($r);
            $run=$dom->createElementNS($ns,'w:r');if($style)$run->appendChild($style->cloneNode(true));
            foreach(preg_split('/\r\n|\r|\n/',$value) as $i=>$line){if($i)$run->appendChild($dom->createElementNS($ns,'w:br'));$t=$dom->createElementNS($ns,'w:t');$t->setAttributeNS('http://www.w3.org/XML/1998/namespace','xml:space','preserve');$t->appendChild($dom->createTextNode($line));$run->appendChild($t);}
            $p->appendChild($run);
        };
        $date=trim((string)($record['defense_date']??''));$date=$date!==''&&strtotime($date)!==false?date('F j, Y',strtotime($date)):'';$time=trim((string)($record['defense_time']??''));if($time!=='')$date.=($date!==''?' ':'').$time;
        $adviser=trim((string)($record['adviser_name']??''))?:trim((string)($record['adviser']??''));
        foreach([1=>$date,2=>$record['title']??'',3=>$record['members']??'',4=>$adviser,5=>$record['evaluator_name']??''] as $row=>$value)$write($cell(0,$row,1),(string)$value);
        $locations=['FR1.1'=>[1,2],'FR1.2'=>[1,3],'FR1.3'=>[1,4],'FR1.4'=>[1,5],'ARC2.1'=>[1,7],'ARC2.2'=>[1,8],'ARC2.3'=>[1,9],'DP3.1'=>[1,11],'DP3.2'=>[1,12],'PMD4.1'=>[2,1],'PMD4.2'=>[2,2],'PMD4.3'=>[2,3]];
        foreach($locations as $code=>[$table,$row]){if(trim($cell($table,$row,0)->textContent)!==$code)throw new RuntimeException('E3 rubric mapping mismatch.');$write($cell($table,$row,2),(string)$record[$criteria[$code]['key']]);}
        $subtotals=[];
        foreach($criteria as $criterion){$category=$criterion['category'];$subtotals[$category]=($subtotals[$category]??0)+(float)$validation['scores'][$criterion['key']];}
        foreach([[1,1,1,'I. Functionality and Results'],[1,6,1,'II. Academic Rigour and Conclusion'],[1,10,1,'III. Defence and Presentation'],[2,0,1,'IV. Printed Manuscript and Documentation Quality']] as [$table,$row,$column,$category]){
            $heading=$cell($table,$row,$column);$write($heading,trim($heading->textContent).' | Subtotal: '.number_format($subtotals[$category],2,'.',''));
        }
        $total=number_format($validation['total'],2,'.','');$write($cell(2,4,2),$total);
        $stageResult=e3_stage_verdict_from_score($validation['total']);$recommendation=$stageResult['label'];$fuzzy=number_format((float)$stageResult['fuzzy']['defuzz'],2,'.','');
        $official=(string)($record['published_official_verdict']??'Pending confirmation');
        $write($cell(3,0,1),$total." / 100\nMamdani fuzzy output: ".$fuzzy." / 100\nIndividual recommendation: ".$recommendation."\nOfficial verdict: ".$official);
        $label=e3_verdict($validation['total'])['label'];$matched=0;
        for($row=1;$row<=5;$row++){if(trim($cell(4,$row,1)->textContent)===$label){$boxes=$xp->query('.//w:t[text()="☐"]',$cell(4,$row,0));if($boxes->length!==1)throw new RuntimeException('Unexpected E3 verdict checkbox.');$boxes->item(0)->nodeValue='☒';$matched++;}}
        if($matched!==1)throw new RuntimeException('E3 verdict mapping mismatch.');
        $body=$xp->query('/w:document/w:body')->item(0);$section=$xp->query('./w:sectPr',$body)->item(0);if(!$section)throw new RuntimeException('Missing E3 section.');
        $signature=$xp->query('./w:p[contains(., "PART 4:") and contains(., "SIGNATURE")]',$body);if($signature->length!==1)throw new RuntimeException('Missing or ambiguous E3 signature section.');$signatureHeading=$signature->item(0);
        $labels=$xp->query('following-sibling::w:p[contains(., "Panel Member") and contains(., "Date")]',$signatureHeading);if($labels->length!==1)throw new RuntimeException('Missing or ambiguous E3 signature labels.');$signatureLabels=$labels->item(0);
        $drawingCount=0;for($node=$signatureHeading->nextSibling;$node&&$node!==$signatureLabels;$node=$node->nextSibling){if(!$node instanceof DOMElement)continue;if($node->namespaceURI!==$ns||$node->localName!=='p')throw new RuntimeException('Unexpected E3 signature section structure.');$drawingCount+=$xp->query('.//w:drawing',$node)->length;}
        if(!$node||$drawingCount>1)throw new RuntimeException('Missing or ambiguous E3 signature drawing.');
        if($drawingCount===0){$official=new DOMDocument();$asset=__DIR__.'/../resources/templates/ceit-ur-e3-signature.xml';if(!is_file($asset)||!$official->load($asset,LIBXML_NONET))throw new RuntimeException('Official E3 signature-line asset is unavailable.');$assetXp=new DOMXPath($official);$assetXp->registerNamespace('w',$ns);if($official->documentElement->namespaceURI!==$ns||$official->documentElement->localName!=='p'||$assetXp->query('/w:p//w:drawing')->length!==1)throw new RuntimeException('Invalid official E3 signature-line asset.');$body->insertBefore($dom->importNode($official->documentElement,true),$signatureLabels);}
        $feedback=[];foreach($criteria as $code=>$criterion){$value=$comments[$code]??'';if($value!=='')$feedback[]=[$code,$value];}
        $legacy=(string)($record['revisions']??'');if($legacy!=='')$feedback[]=['Legacy feedback - review required',$legacy];
        $remarks=(string)($record['remarks']??'');if($remarks!=='')$feedback[]=['General comments',$remarks];
        $continuation=count($feedback)>13;foreach($feedback as [$code,$value])if(mb_strlen($value,'UTF-8')>55||strpbrk($value,"\r\n")!==false||mb_strlen($code,'UTF-8')>12)$continuation=true;
        if(!$continuation){
            $empty=static function($node)use($xp,$ns):bool{return $node instanceof DOMElement&&$node->namespaceURI===$ns&&$node->localName==='p'&&trim($node->textContent)===''&&$xp->query('.//w:drawing|.//w:pict|.//w:br|.//w:fldChar|.//w:instrText|.//w:sectPr|.//w:bookmarkStart|.//w:bookmarkEnd|.//w:tab',$node)->length===0;};
            $previous=$signatureHeading->previousSibling;while($previous&&!($previous instanceof DOMElement))$previous=$previous->previousSibling;if($empty($previous))$body->removeChild($previous);
            $kept=false;for($node=$signatureHeading->nextSibling;$node&&$node!==$signatureLabels;){$next=$node->nextSibling;if($empty($node)){if(!$kept)$kept=true;else $body->removeChild($node);}$node=$next;}
            $last=$section->previousSibling;while($last&&!($last instanceof DOMElement))$last=$last->previousSibling;if($last!==$signatureLabels&&$empty($last))$body->removeChild($last);
            foreach($feedback as $i=>[$code,$value]){[$table,$row]=$i<4?[5,$i+1]:[6,$i-4];$write($cell($table,$row,0),$code);$write($cell($table,$row,1),$value);}
            $first=$tables->item(5);$second=$tables->item(6);$between=$second->previousSibling;while($between&&!($between instanceof DOMElement))$between=$between->previousSibling;if(!$empty($between)||$between->previousSibling!==$first)throw new RuntimeException('Unexpected comments table separation.');
            foreach(iterator_to_array($xp->query('./w:tr',$second)) as $row)$first->appendChild($row);$body->removeChild($between);$body->removeChild($second);
            $headingPr=$xp->query('./w:pPr',$signatureHeading)->item(0);$headingSpacing=$dom->createElementNS($ns,'w:spacing');$headingSpacing->setAttributeNS($ns,'w:before','60');$headingPr->insertBefore($headingSpacing,$xp->query('./w:ind',$headingPr)->item(0));$signatureLine=$xp->query('preceding-sibling::w:p[1][.//w:drawing]',$signatureLabels)->item(0);if(!$signatureLine)throw new RuntimeException('Missing signature line.');$lineSpacing=$xp->query('./w:pPr/w:spacing',$signatureLine)->item(0);if(!$lineSpacing||$lineSpacing->getAttributeNS($ns,'after')!=='130')throw new RuntimeException('Unexpected signature spacing.');$lineSpacing->setAttributeNS($ns,'w:after','70');$spacer=$signatureHeading->nextSibling;while($spacer&&!($spacer instanceof DOMElement))$spacer=$spacer->nextSibling;if(!$empty($spacer))throw new RuntimeException('Missing signature spacer.');$spacerSpacing=$xp->query('./w:pPr/w:spacing',$spacer)->item(0);if(!$spacerSpacing)throw new RuntimeException('Missing spacer formatting.');$spacerSpacing->setAttributeNS($ns,'w:line','120');$spacerSpacing->setAttributeNS($ns,'w:lineRule','exact');
        }
        else {
            $write($cell(5,1,1),'See evaluator feedback continuation before the signature section.');
            $unusedCommentsTable=$tables->item(6);if($unusedCommentsTable&&$unusedCommentsTable->parentNode===$body)$body->removeChild($unusedCommentsTable);
            $signatureHeadingPr=$xp->query('./w:pPr',$signatureHeading)->item(0);if(!$signatureHeadingPr){$signatureHeadingPr=$dom->createElementNS($ns,'w:pPr');$signatureHeading->insertBefore($signatureHeadingPr,$signatureHeading->firstChild);}if(!$xp->query('./w:pageBreakBefore',$signatureHeadingPr)->length)$signatureHeadingPr->appendChild($dom->createElementNS($ns,'w:pageBreakBefore'));

            // Keep the actual signature paragraphs together after all continuation tables.
            $signatureParagraphs=[];$drawingCount=0;$labels=null;
            for($node=$signatureHeading;$node&&$node!==$section;$node=$node->nextSibling){
                if(!$node instanceof DOMElement)continue;
                if($node->namespaceURI!==$ns||$node->localName!=='p')throw new RuntimeException('Unexpected E3 signature section structure.');
                $signatureParagraphs[]=$node;$drawingCount+=$xp->query('.//w:drawing',$node)->length;
                if(str_contains($node->textContent,'Panel Member')&&str_contains($node->textContent,'Date')){$labels=$node;break;}
            }
            if(!$labels||$drawingCount!==1)throw new RuntimeException('Missing E3 signature drawing or labels.');
            foreach($signatureParagraphs as $paragraph){if($paragraph===$labels)break;$pPr=$xp->query('./w:pPr',$paragraph)->item(0);if(!$pPr){$pPr=$dom->createElementNS($ns,'w:pPr');$paragraph->insertBefore($pPr,$paragraph->firstChild);}if(!$xp->query('./w:keepNext',$pPr)->length){$style=$xp->query('./w:pStyle',$pPr)->item(0);$pPr->insertBefore($dom->createElementNS($ns,'w:keepNext'),$style?$style->nextSibling:$pPr->firstChild);}}
            // Each entry has its own repeating table header. Word processors
            // repeat it when a single comment row flows onto another page.
            foreach($feedback as [$code,$value]){
                $table=$dom->createElementNS($ns,'w:tbl');$header=$dom->createElementNS($ns,'w:tr');$pr=$dom->createElementNS($ns,'w:trPr');$pr->appendChild($dom->createElementNS($ns,'w:tblHeader'));$header->appendChild($pr);$hc=$dom->createElementNS($ns,'w:tc');$hp=$dom->createElementNS($ns,'w:p');$hpp=$dom->createElementNS($ns,'w:pPr');$hpp->appendChild($dom->createElementNS($ns,'w:keepNext'));$hp->appendChild($hpp);$hc->appendChild($hp);$write($hc,"CEIT-UR-E3: Individual evaluator feedback continuation\nProject: ".(string)($record['title']??'')."\nEvaluator: ".(string)($record['evaluator_name']??'')."\n".(isset($criteria[$code])?'Item Code: ':'Feedback: ').$code);$header->appendChild($hc);$table->appendChild($header);
                $row=$dom->createElementNS($ns,'w:tr');$c=$dom->createElementNS($ns,'w:tc');$c->appendChild($dom->createElementNS($ns,'w:p'));$row->appendChild($c);$table->appendChild($row);$write($c,$value);$body->insertBefore($table,$signatureHeading);$sep=$dom->createElementNS($ns,'w:p');$sp=$dom->createElementNS($ns,'w:pPr');$ss=$dom->createElementNS($ns,'w:spacing');foreach(['before'=>'0','after'=>'0','line'=>'1','lineRule'=>'exact'] as $k=>$v)$ss->setAttributeNS($ns,'w:'.$k,$v);$sp->appendChild($ss);$sep->appendChild($sp);$body->insertBefore($sep,$signatureHeading);
            }
        }
        if(!$zip->addFromString('word/document.xml',$dom->saveXML()))throw new RuntimeException('Unable to write E3 document.');
    } finally {$zip->close();}
}
