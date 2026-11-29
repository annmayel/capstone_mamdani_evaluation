<?php
declare(strict_types=1);

require_once __DIR__ . '/proposal_evaluation.php';

/** Populate a private copy of the original CEIT-T07A document. */
function ceit_t07a_populate_docx(string $source, string $destination, array $record): void
{
    if (!copy($source, $destination)) throw new RuntimeException('Unable to copy score sheet template.');
    $zip = new ZipArchive();
    if ($zip->open($destination) !== true) throw new RuntimeException('Unable to open score sheet template.');
    try {
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false) throw new RuntimeException('Missing document XML.');
        $dom = new DOMDocument();
        if (!$dom->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Invalid document XML.');
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $tables = $xp->query('/w:document/w:body/w:tbl');
        if ($tables->length !== 5) throw new RuntimeException('Unexpected CEIT-T07A table structure.');
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        // Word and LibreOffice interpret the source Heading 1 indent
        // differently. Centre only this title in the generated copy.
        $title = $xp->query('/w:document/w:body/w:p[w:r/w:t[contains(., "THESIS/CAPSTONE PROPOSAL HEARING")]]')->item(0);
        if (!$title) throw new RuntimeException('Missing official title.');
        $titleProperties = $xp->query('./w:pPr', $title)->item(0);
        if (!$titleProperties) throw new RuntimeException('Missing official title properties.');
        $indent = $dom->createElementNS($ns, 'w:ind');
        $indent->setAttributeNS($ns, 'w:left', '0');
        $titleProperties->appendChild($indent);
        $alignment = $dom->createElementNS($ns, 'w:jc');
        $alignment->setAttributeNS($ns, 'w:val', 'center');
        $titleProperties->appendChild($alignment);
        // Keep the four official college headings on one line in LibreOffice
        // while retaining their original paragraph alignment and indentation.
        $collegeHeadings = $xp->query('/w:document/w:body/w:p[w:r/w:t[contains(., "COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY")]]');
        if ($collegeHeadings->length !== 4) throw new RuntimeException('Unexpected college heading structure.');
        foreach ($collegeHeadings as $heading) {
            foreach ($xp->query('./w:r[w:t[contains(., "COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY")]]', $heading) as $run) {
                $properties = $xp->query('./w:rPr', $run)->item(0);
                if (!$properties) { $properties = $dom->createElementNS($ns, 'w:rPr'); $run->insertBefore($properties, $run->firstChild); }
                foreach (['sz', 'szCs'] as $sizeName) {
                    $size = $xp->query('./w:' . $sizeName, $properties)->item(0);
                    if (!$size) { $size = $dom->createElementNS($ns, 'w:' . $sizeName); $properties->appendChild($size); }
                    $size->setAttributeNS($ns, 'w:val', '18');
                }
            }
        }
        // The first-page table ends with a merged row containing PFO1.3 and
        // LTS2.1; Word keeps that row intact on the following page.
        $sharedRow = $xp->query('./w:tr[5]', $tables->item(1))->item(0);
        $sharedProperties = $xp->query('./w:trPr', $sharedRow)->item(0);
        if (!$sharedProperties) { $sharedProperties = $dom->createElementNS($ns, 'w:trPr'); $sharedRow->insertBefore($sharedProperties, $sharedRow->firstChild); }
        $sharedProperties->appendChild($dom->createElementNS($ns, 'w:cantSplit'));
        // Keep the form's feedback rows intact and their column headings with
        // the first row, as in the original Word pagination.
        foreach ([3,4] as $tableIndex) {
            foreach ($xp->query('./w:tr', $tables->item($tableIndex)) as $index => $row) {
                if ($tableIndex === 3 && $index === 0) continue;
                $properties = $xp->query('./w:trPr', $row)->item(0);
                if (!$properties) { $properties = $dom->createElementNS($ns, 'w:trPr'); $row->insertBefore($properties, $row->firstChild); }
                $properties->appendChild($dom->createElementNS($ns, 'w:cantSplit'));
            }
        }
        $keepWithNext = static function (DOMElement $paragraph) use ($dom, $xp, $ns): void {
            $properties = $xp->query('./w:pPr', $paragraph)->item(0);
            if (!$properties) {
                $properties = $dom->createElementNS($ns, 'w:pPr');
                $paragraph->insertBefore($properties, $paragraph->firstChild);
            }
            if ($xp->query('./w:keepNext', $properties)->length === 0) {
                $properties->appendChild($dom->createElementNS($ns, 'w:keepNext'));
            }
        };
        // The original header's indentation and double space make LibreOffice
        // wrap its final letter. Give the text its existing cell's full width.
        $itemHeader = $xp->query('./w:tr[1]/w:tc[1]/w:p', $tables->item(3))->item(0);
        $itemText = $itemHeader ? $xp->query('./w:r/w:t', $itemHeader)->item(0) : null;
        $itemIndent = $itemHeader ? $xp->query('./w:pPr/w:ind', $itemHeader)->item(0) : null;
        if (!$itemText || trim(preg_replace('/\s+/', ' ', $itemText->textContent)) !== 'Item Code' || !$itemIndent) throw new RuntimeException('Missing Item Code header.');
        $itemText->nodeValue = 'Item Code';
        $itemIndent->parentNode->removeChild($itemIndent);
        $itemRun = $itemText->parentNode;
        $itemRunProperties = $xp->query('./w:rPr', $itemRun)->item(0);
        if (!$itemRunProperties) { $itemRunProperties = $dom->createElementNS($ns, 'w:rPr'); $itemRun->insertBefore($itemRunProperties, $itemRun->firstChild); }
        foreach (['sz', 'szCs'] as $sizeName) {
            $size = $xp->query('./w:' . $sizeName, $itemRunProperties)->item(0);
            if (!$size) { $size = $dom->createElementNS($ns, 'w:' . $sizeName); $itemRunProperties->appendChild($size); }
            $size->setAttributeNS($ns, 'w:val', '14');
        }
        foreach ($xp->query('./w:tr[1]/w:tc/w:p', $tables->item(3)) as $paragraph) $keepWithNext($paragraph);
        // Keep the last official feedback row, the intervening spacer
        // paragraphs, the signature line, and its label as one group when
        // the renderer can fit them together. Do not shrink the form's rows.
        foreach ($xp->query('./w:tr[last()]/w:tc/w:p[last()]', $tables->item(4)) as $paragraph) $keepWithNext($paragraph);
        $following = $tables->item(4)->nextSibling;
        $foundSignature = false;
        while ($following) {
            if ($following instanceof DOMElement && $following->localName === 'p') {
                if (str_contains($following->textContent, 'Panel’s Signature')) { $foundSignature = true; break; }
                $keepWithNext($following);
            }
            $following = $following->nextSibling;
        }
        if (!$foundSignature) throw new RuntimeException('Missing official signature label.');
        // LibreOffice otherwise places the document identification over the
        // logo group. Keep the text in the right-hand footer area.
        for ($i=0; $i<$zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (!preg_match('~^word/footer[0-9]+\.xml$~', $entry)) continue;
            $footer = new DOMDocument();
            if (!$footer->loadXML($zip->getFromName($entry), LIBXML_NONET)) throw new RuntimeException('Invalid footer XML.');
            $fx = new DOMXPath($footer); $fx->registerNamespace('w', $ns);
            foreach ($fx->query('//w:p[w:r/w:t[contains(., "Thesis and Capstone Proposal Hearing")]]/w:pPr') as $properties) {
                $footerIndent = $fx->query('./w:ind', $properties)->item(0);
                if (!$footerIndent) { $footerIndent = $footer->createElementNS($ns, 'w:ind'); $properties->appendChild($footerIndent); }
                $footerIndent->setAttributeNS($ns, 'w:left', '3600');
                $footerIndent->setAttributeNS($ns, 'w:hanging', '0');
            }
            if (!$zip->addFromString($entry, $footer->saveXML())) throw new RuntimeException('Unable to write footer.');
        }
        $cell = static function (int $table, int $row, int $column) use ($xp, $tables): DOMElement {
            $node = $xp->query('./w:tr[' . ($row + 1) . ']/w:tc[' . ($column + 1) . ']', $tables->item($table))->item(0);
            if (!$node instanceof DOMElement) throw new RuntimeException('Missing score sheet cell.');
            return $node;
        };
        $write = static function (DOMElement $target, string $value) use ($dom, $xp): void {
            $paragraph = $xp->query('./w:p[1]', $target)->item(0);
            if (!$paragraph) throw new RuntimeException('Missing score sheet paragraph.');
            foreach (iterator_to_array($xp->query('./w:r', $paragraph)) as $run) $paragraph->removeChild($run);
            $run = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
            $text = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
            $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $text->appendChild($dom->createTextNode($value));
            $run->appendChild($text); $paragraph->appendChild($run);
        };
        $date = trim((string)($record['defense_date'] ?? ''));
        $date = $date !== '' && strtotime($date) !== false ? date('F j, Y', strtotime($date)) : '';
        $adviser = trim((string)($record['adviser_name'] ?? '')) ?: trim((string)($record['adviser'] ?? ''));
        foreach ([1=>$date, 2=>$record['title'] ?? '', 3=>$record['members'] ?? '', 4=>$adviser, 5=>$record['evaluator_name'] ?? ''] as $row=>$value) $write($cell(0, $row, 1), (string)$value);
        $map = ['pfo1_1'=>[1,2,2], 'pfo1_2'=>[1,3,2], 'lts2_2'=>[2,0,2], 'lts2_3'=>[2,1,2], 'msa3_1'=>[2,3,2], 'msa3_2'=>[2,4,2], 'msa3_3'=>[2,5,2], 'ppr4_1'=>[2,7,2], 'ppr4_2'=>[2,8,2]];
        foreach ($map as $key=>$location) $write($cell(...$location), (string)($record[$key] ?? ''));
        // Mirror the three original rubric paragraphs in the merged score cell.
        // The middle paragraph corresponds to the chapter heading and stays blank.
        $shared = $cell(1,4,1);
        $sourceParagraphs = $xp->query('./w:p', $cell(1,4,0));
        if ($sourceParagraphs->length !== 3) throw new RuntimeException('Unexpected merged score cell structure.');
        foreach (iterator_to_array($xp->query('./w:p', $shared)) as $p) $shared->removeChild($p);
        foreach (['pfo1_3', null, 'lts2_1'] as $index => $key) {
            $p = $sourceParagraphs->item($index)->cloneNode(true);
            foreach (iterator_to_array($xp->query('./w:r', $p)) as $run) $p->removeChild($run);
            $ind = $xp->query('./w:pPr/w:ind', $p)->item(0);
            if ($ind) $ind->parentNode->removeChild($ind);
            $shared->appendChild($p);
            if ($key !== null) {
                $run = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
                $text = $dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
                $text->appendChild($dom->createTextNode((string)($record[$key] ?? '')));
                $run->appendChild($text); $p->appendChild($run);
                // The PFO1.3 description occupies three lines in the source.
                // Keep the following score below the intervening chapter heading.
                if ($index === 0) {
                    $run->appendChild($dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:br'));
                    $run->appendChild($dom->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:br'));
                }
            }
        }
        $write($cell(2,9,1), (string)($record['total_score'] ?? ''));
        $total = $record['total_score'] ?? null;
        if ($total !== null && $total !== '') {
            $verdict = official_verdict_from_score((float)$total)['label'];
            $matches = 0;
            foreach ($xp->query('/w:document/w:body/w:p//w:t') as $textNode) {
                $textValue = $textNode->textContent;
                if (str_contains($textValue, 'Final Calculated Score: __________')) {
                    $textNode->nodeValue = str_replace('__________', (string)$total, $textValue);
                }
                if (str_starts_with($textValue, '[ ] ' . $verdict)) {
                    $textNode->nodeValue = substr_replace($textValue, '[X]', 0, 3); $matches++;
                }
            }
            if ($matches !== 1) throw new RuntimeException('Unable to identify verdict in template.');
        }
        $feedback = [];
        foreach (proposal_criteria() as $code=>$criterion) {
            $comment = (string)($record[$criterion['comment_key']] ?? '');
            if (trim($comment) !== '') $feedback[] = [$code, $comment];
        }
        foreach (['overall_comments'=>'Comments', 'recommendations'=>'Recommendations', 'required_revisions'=>'Revisions'] as $key=>$label) {
            $value = (string)($record[$key] ?? '');
            if (trim($value) !== '') $feedback[] = [$label, $value];
        }
        // Preserve the original form when feedback cannot fit its fixed rows.
        // A continuation after the signature carries the complete text.
        $continuation = count($feedback) > 8;
        foreach ($feedback as $entry) {
            if (mb_strlen($entry[1], 'UTF-8') > 100 || strpbrk($entry[1], "\r\n") !== false) $continuation = true;
        }
        if ($continuation) {
            $write($cell(3,1,1), 'See feedback continuation after the signature page.');
            $body = $xp->query('/w:document/w:body')->item(0);
            $section = $xp->query('./w:sectPr', $body)->item(0);
            if (!$section) throw new RuntimeException('Missing document section.');
            $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $page = $dom->createElementNS($namespace, 'w:p');
            $run = $dom->createElementNS($namespace, 'w:r');
            $break = $dom->createElementNS($namespace, 'w:br');
            $break->setAttributeNS($namespace, 'w:type', 'page');
            $run->appendChild($break); $page->appendChild($run); $body->insertBefore($page, $section);
            // A repeating table header follows Word's pagination without
            // changing the official form's existing header or page layout.
            $table = $dom->createElementNS($namespace, 'w:tbl');
            $header = $dom->createElementNS($namespace, 'w:tr');
            $headerProperties = $dom->createElementNS($namespace, 'w:trPr');
            $headerProperties->appendChild($dom->createElementNS($namespace, 'w:tblHeader'));
            $header->appendChild($headerProperties);
            $headerCell = $dom->createElementNS($namespace, 'w:tc');
            $headerParagraph = $dom->createElementNS($namespace, 'w:p');
            $headerRun = $dom->createElementNS($namespace, 'w:r');
            $headerText = $dom->createElementNS($namespace, 'w:t');
            $headerText->appendChild($dom->createTextNode('CEIT-T07A: Feedback continuation - Evaluator'));
            $headerRun->appendChild($headerText); $headerParagraph->appendChild($headerRun);
            $headerCell->appendChild($headerParagraph); $header->appendChild($headerCell); $table->appendChild($header);
            foreach ($feedback as [$label, $value]) {
                $row = $dom->createElementNS($namespace, 'w:tr');
                $entryCell = $dom->createElementNS($namespace, 'w:tc');
                $paragraph = $dom->createElementNS($namespace, 'w:p');
                $run = $dom->createElementNS($namespace, 'w:r');
                $lines = preg_split('/\r\n|\r|\n/', ($label !== '' ? $label . ': ' : '') . $value);
                foreach ($lines as $index => $line) {
                    if ($index > 0) $run->appendChild($dom->createElementNS($namespace, 'w:br'));
                    $text = $dom->createElementNS($namespace, 'w:t');
                    $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                    $text->appendChild($dom->createTextNode($line)); $run->appendChild($text);
                }
                $paragraph->appendChild($run); $entryCell->appendChild($paragraph);
                $row->appendChild($entryCell); $table->appendChild($row);
            }
            $body->insertBefore($table, $section);
        } else {
            foreach ($feedback as $i=>$entry) {
                [$table,$row] = $i < 5 ? [3,$i+1] : [4,$i-5];
                $general = in_array($entry[0], ['Comments', 'Recommendations', 'Revisions'], true);
                $write($cell($table,$row,0), $general ? '' : $entry[0]);
                $write($cell($table,$row,1), $general ? $entry[0] . ': ' . $entry[1] : $entry[1]);
            }
        }
        if (!$zip->addFromString('word/document.xml', $dom->saveXML())) throw new RuntimeException('Unable to write populated document.');
    } finally { $zip->close(); }
}
