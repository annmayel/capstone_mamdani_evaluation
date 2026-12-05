<?php
declare(strict_types=1);
/** The caller must authorize the released record before calling this function. */
function e4_load_student_pdf_generator(string $autoloadPath,string $generatorPath): void {
 if(!is_file($autoloadPath)||!is_readable($autoloadPath))throw new RuntimeException('PDF dependency unavailable.');
 require_once $autoloadPath;
 require_once $generatorPath;
 if(!class_exists('FPDF')||!function_exists('ceit_ur_e4_pdf'))throw new RuntimeException('PDF dependency unavailable.');
}
