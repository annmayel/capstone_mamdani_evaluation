<?php
declare(strict_types=1);

// Synthetic fixtures only. Run inside the application image with no network.
require_once __DIR__ . '/../php/ceit_ur_e3_template.php';
require_once __DIR__ . '/../php/ceit_t07a_converter.php';
if (PHP_OS_FAMILY !== 'Linux') throw new RuntimeException('This fixture must run on Linux.');
$output = $argv[1] ?? '';
if (!is_dir($output) || !is_writable($output)) throw new RuntimeException('A writable output directory is required.');
$template = __DIR__ . '/../resources/templates/ceit-ur-e3.docx';
$criteria = e3_criteria();
$make = static function (string $name, float $total, array $comments, bool $original=false, bool $distinct=false) use ($output, $template, $criteria): void {
    $record = ['title'=>'Synthetic Linux Project','members'=>'Synthetic Student A; Synthetic Student B',
        'adviser'=>'Synthetic Adviser','evaluator_name'=>'Synthetic Evaluator','defense_date'=>'2026-12-01','total_score'=>(string)$total];
    $left=$total;
    $index=0;foreach ($criteria as $criterion) { $score=$distinct?(++$index)/4:min($left,$criterion['maximum']); $record[$criterion['key']]=(string)$score; $left-=$score; }
    $dir=sys_get_temp_dir().'/e3-ci-'.bin2hex(random_bytes(12));
    if (!mkdir($dir,0700)) throw new RuntimeException('Could not create private temporary directory.');
    try {
        $sanitized=$dir.'/sanitized-template.docx';
        if (!copy($template,$sanitized)) throw new RuntimeException('Could not copy official template.');
        $source=new ZipArchive();$copy=new ZipArchive();
        if($source->open($template)!==true||$copy->open($sanitized)!==true)throw new RuntimeException('Cannot inspect template package.');
        try {
            for($i=0;$i<$source->numFiles;$i++){
                $entry=$source->getNameIndex($i);
                if(preg_match('~(^customXml/|^word/(comments|people|persons)|^docProps/custom)~i',$entry))throw new RuntimeException('Unexpected potentially identifying DOCX part: '.$entry);
            }
            $core='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>CEIT-UR-E3 synthetic verification</dc:title></cp:coreProperties>';
            $app='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Synthetic verification</Application></Properties>';
            if(!$copy->addFromString('docProps/core.xml',$core)||!$copy->addFromString('docProps/app.xml',$app))throw new RuntimeException('Cannot sanitize DOCX properties.');
        } finally {$source->close();$copy->close();}
        // Only metadata parts may differ; all visual structure and assets stay byte-identical.
        if($source->open($template)!==true||$copy->open($sanitized)!==true)throw new RuntimeException('Cannot verify sanitized template.');
        try {for($i=0;$i<$source->numFiles;$i++){$entry=$source->getNameIndex($i);if(in_array($entry,['docProps/core.xml','docProps/app.xml'],true))continue;if($copy->getFromName($entry)!==$source->getFromIndex($i))throw new RuntimeException('Visual package changed: '.$entry);}}
        finally {$source->close();$copy->close();}
        if ($original) {
            if (!copy($sanitized,$dir.'/'.$name.'.docx')) throw new RuntimeException('Could not copy sanitized template.');
        } else ceit_ur_e3_populate_docx($sanitized,$dir.'/'.$name.'.docx',$record,$comments);
        if (in_array($name,['short','long'],true) && !copy($dir.'/'.$name.'.docx',$output.'/'.$name.'.docx')) throw new RuntimeException('Could not retain diagnostic DOCX.');
        $profile='file://'.str_replace('%2F','/',rawurlencode($dir.'/profile'));
        ceit_t07a_run_converter(['soffice','-env:UserInstallation='.$profile,'--headless','--convert-to','pdf','--outdir',$dir,$dir.'/'.$name.'.docx'],$dir,120);
        $pdf=file_get_contents($dir.'/'.$name.'.pdf');
        if ($pdf===false || !str_starts_with($pdf,'%PDF-') || file_put_contents($output.'/'.$name.'.pdf',$pdf)===false) throw new RuntimeException('Invalid PDF output.');
    } finally {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($items as $item) { if($item->isDir()&&!$item->isLink()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
        rmdir($dir);
    }
};
$comments=[];foreach($criteria as $code=>$criterion) $comments[$code]='Feedback '.$code;
$make('original',100,[],true);
$make('short',100,$comments);
$make('distinct-scores',19.5,[],false,true);
$long=$comments;$long['FR1.1']=str_repeat('E3LONGWORD ',2000);
$make('long',100,$long);
foreach([25,55,70,85,98] as $score) $make('verdict-'.$score,$score,[]);
echo "Linux E3 synthetic PDFs generated\n";
