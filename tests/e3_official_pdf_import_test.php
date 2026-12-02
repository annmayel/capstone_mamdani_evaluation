<?php
declare(strict_types=1);

require_once __DIR__ . '/../php/vendor/autoload.php';

$template = __DIR__ . '/../resources/templates/ceit-ur-e3-official-normalized.pdf';
$expected = '54c71ef3578ba522932edbb6b70f00ee7d09e3f6501d5bc3836529e970ec9a90';
if (!is_file($template) || hash_file('sha256', $template) !== $expected) {
    throw new RuntimeException('The verified E3 PDF template is missing or changed.');
}
$footerless = __DIR__ . '/../resources/templates/ceit-ur-e3-official-footerless.pdf';
if (!is_file($footerless) || hash_file('sha256', $footerless) !== '23014a67870c3d6e7311d74ff126852cf4dc567415b156cb70b595b48ee19d8d') {
    throw new RuntimeException('The footerless E3 PDF template is missing or changed.');
}

$pdf = new setasign\Fpdi\Fpdi('P', 'pt');
$count = $pdf->setSourceFile($footerless);
if ($count !== 4) throw new RuntimeException('The official E3 template must have four pages.');
for ($page = 1; $page <= $count; ++$page) {
    $id = $pdf->importPage($page);
    $size = $pdf->getTemplateSize($id);
    if (abs($size['width'] - 596) > 1 || abs($size['height'] - 842) > 1) {
        throw new RuntimeException('Unexpected E3 page dimensions.');
    }
    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
    $pdf->useTemplate($id);
}
$output = $pdf->Output('S');
if (!str_starts_with($output, '%PDF-')) throw new RuntimeException('Invalid imported PDF.');
echo "e3_official_pdf_import: ok\n";
