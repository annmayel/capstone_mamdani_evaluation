// Run against the synthetic Word/LibreOffice PDF with pdfjs-dist installed.
import { resolve } from 'node:path';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
const require = createRequire(import.meta.url);
const packageRoot = process.env.CEIT_PDFJS_ROOT;
if (!packageRoot || !process.argv[2]) throw new Error('Set CEIT_PDFJS_ROOT and supply the synthetic PDF path.');
const { DOMMatrix, ImageData, Path2D } = require(resolve(packageRoot, '@napi-rs/canvas'));
Object.assign(globalThis, { DOMMatrix, ImageData, Path2D });
const pdfjs = await import(pathToFileURL(resolve(packageRoot, 'pdfjs-dist/legacy/build/pdf.mjs')).href);
const pdf = await pdfjs.getDocument({url:resolve(process.argv[2]),useSystemFonts:true}).promise;
let body = '';
for (let i=1;i<=pdf.numPages;i++) {
  const page = await pdf.getPage(i);
  const content = await page.getTextContent();
  // Exclude the document footer, which can interrupt a sentence at page breaks.
  body += content.items.filter(item => item.transform[5] > 80 && !item.str.includes('CEIT-T07A: Feedback continuation - Evaluator')).map(item => item.str).join('');
}
body = body.replace(/\s/g, '');
for (const code of ['PFO1.1','PFO1.2','PFO1.3','LTS2.1','LTS2.2','LTS2.3','MSA3.1','MSA3.2','MSA3.3','PPR4.1','PPR4.2']) {
  const expected = (code + ': ' + code + ' ' + 'Synthetic detailed feedback for testing. '.repeat(20) + 'END-' + code).replace(/\s/g, '');
  if (!body.includes(expected)) {
    const start = body.indexOf(code + ':' + code);
    const end = body.indexOf('END-' + code, start);
    throw new Error('Incomplete PDF feedback for ' + code + ': ' + body.slice(start, end + code.length + 4));
  }
}
for (const text of ['First recommendation.','Second recommendation.']) {
  if (!body.includes(text.replace(/\s/g, ''))) throw new Error('Missing recommendation: ' + text);
}
console.log('Each synthetic criterion comment and recommendation is complete.');
