// Supply the directory containing the seven synthetic PDFs and CEIT_PDFJS_ROOT.
import { resolve } from 'node:path';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
const root = process.env.CEIT_PDFJS_ROOT, directory = process.argv[2];
if (!root || !directory) throw new Error('Set CEIT_PDFJS_ROOT and supply the fixture directory.');
const require = createRequire(import.meta.url);
Object.assign(globalThis, require(resolve(root, '@napi-rs/canvas')));
const pdfjs = await import(pathToFileURL(resolve(root, 'pdfjs-dist/legacy/build/pdf.mjs')).href);
const heading = 'COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY';
for (const name of ['ceit-empty','ceit-full','ceit-long','mapping-a','mapping-b','mapping-empty','mapping-long']) {
  const pdf = await pdfjs.getDocument({url:resolve(directory, `${name}.pdf`),useSystemFonts:true}).promise;
  let count = 0;
  for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber++) {
    const content = await (await pdf.getPage(pageNumber)).getTextContent();
    const lines = new Map();
    for (const item of content.items) {
      if (!item.str) continue;
      const y = Math.round(item.transform[5]);
      lines.set(y, (lines.get(y) || '') + item.str);
    }
    for (const line of lines.values()) {
      const normalized = line.replace(/\s+/g, ' ').trim();
      if (normalized.includes(heading)) count++;
      if (normalized.includes('COLLEGE OF ENGINEERING AND INFORMATION') && !normalized.includes(heading)) throw new Error(`${name} page ${pageNumber}: college heading wraps`);
    }
  }
  if (count !== 4) throw new Error(`${name}: expected four intact college headings, got ${count}`);
  console.log(`${name}: ${pdf.numPages} pages, four single-line college headings`);
}
