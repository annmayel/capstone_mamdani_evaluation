// Run against the four PDFs produced by ceit_t07a_comment_fixture_test.php.
import { resolve } from 'node:path';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { assertFeedbackRows } from './ceit_t07a_pdf_rows.mjs';
const root = process.env.CEIT_PDFJS_ROOT, directory = process.argv[2];
if (!root || !directory) throw new Error('Set CEIT_PDFJS_ROOT and supply the fixture PDF directory.');
const require = createRequire(import.meta.url);
Object.assign(globalThis, require(resolve(root, '@napi-rs/canvas')));
const pdfjs = await import(pathToFileURL(resolve(root, 'pdfjs-dist/legacy/build/pdf.mjs')).href);
async function pages(name) {
  const pdf = await pdfjs.getDocument({url:resolve(directory, `mapping-${name}.pdf`),useSystemFonts:true}).promise;
  const result = [];
  for (let i=1; i<=pdf.numPages; i++) result.push((await (await pdf.getPage(i)).getTextContent()).items.filter(x => x.str));
  return result;
}
const a=await pages('a'), b=await pages('b'), empty=await pages('empty'), long=await pages('long');
const pairs = [
  ['PFO1.1','Improve the introduction and provide updated references.'],
  ['PFO1.2','Make the objectives more measurable.'],
  ['PFO1.3','Clarify the project scope and limitations.'],
];
const norm = s => s.replace(/\s+/g,'');
const all = doc => norm(doc.flat().map(x=>x.str).join(''));
assertFeedbackRows(a[3], pairs);
if (all(a).includes(norm('Evaluator B private comment.')) || all(a).includes(norm('Synthetic Evaluator B'))) throw new Error('Evaluator B data in A PDF.');
if (!all(b).includes(norm('Evaluator B private comment.')) || pairs.some(([,comment]) => all(b).includes(norm(comment))) || all(b).includes(norm('Synthetic Evaluator A'))) throw new Error('Evaluator A data in B PDF.');
for (const [code,comment] of pairs) if (empty[3].some(x=>x.str.trim()===code) || all(empty).includes(norm(comment))) throw new Error('Empty feedback generated a row: '+code);
assertFeedbackRows(empty[3], []);
if (empty.slice(3,5).flat().some(x => /^(PFO1\.[123]|LTS2\.[123]|MSA3\.[123]|PPR4\.[12])$/.test(x.str.trim()))) throw new Error('Empty feedback generated an item code.');
if (all(empty).includes(norm('Feedback continuation - Evaluator'))) throw new Error('Empty feedback generated continuation.');
if (all(long).includes(norm('Evaluator B private comment.')) || all(long).includes(norm('Synthetic Evaluator B'))) throw new Error('Evaluator B data in long feedback PDF.');
const continuationItems = long.slice(5).map(page=>page.filter(x=>x.transform[5]>80 && !x.str.includes('Feedback continuation - Evaluator')));
const continuation = continuationItems.map(page=>norm(page.map(x=>x.str).join('')));
const joined=continuation.join('');
let crossing = false;
for (const [code] of pairs) {
  const key=code.replace('.','_').toUpperCase()+'_COMMENT';
  const body = code === 'PFO1.1' ? Array.from({length:75}, (_, i) => `Line ${String(i+1).padStart(3,'0')} evidence.`).join('\n') : 'Synthetic continuation words. '.repeat(58);
  const expected=norm(code+':'+key+' '+body+' END-'+key);
  const start=joined.indexOf(expected);
  if (start<0) throw new Error('Long feedback missing or associated with wrong code: '+code);
  let boundary=0; for (const [index,p] of continuation.slice(0,-1).entries()) { boundary+=p.length; if (start<boundary && start+expected.length>boundary) { crossing=true; const before=continuationItems[index].at(-1), after=continuationItems[index+1][0]; console.log(`${code} crosses pages ${index+6}-${index+7}: last y=${before?.transform[5]}, first y=${after?.transform[5]}`); } }
}
if (!crossing) throw new Error('Long test feedback did not cross a page boundary.');
for (const code of ['PFO1.1','PFO1.2','PFO1.3','LTS2.1','LTS2.2','LTS2.3','MSA3.1','MSA3.2','MSA3.3','PPR4.1','PPR4.2']) {
  const doc = await pages(`single-${code}`);
  assertFeedbackRows(doc[3], [[code, `Distinct feedback for ${code}.`]]);
  if (all(doc).includes(norm('Evaluator B private comment.'))) throw new Error(`Evaluator B data in ${code} PDF`);
  console.log(`${code}: short comment mapped`);
}
console.log('PDF mapping, empty feedback, cross-page association, and evaluator isolation: ok');
