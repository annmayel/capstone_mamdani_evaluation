"""Create the E3 import asset without page-number text; never overwrite input."""
import hashlib
from pathlib import Path
from pypdf import PdfReader, PdfWriter
from pypdf.generic import ContentStream, NameObject
import pdfplumber, sys
source, target = sys.argv[1:]
if Path(target).exists() or Path(source).resolve() == Path(target).resolve():
 raise ValueError('Output must be a new file separate from the source')
expected='54c71ef3578ba522932edbb6b70f00ee7d09e3f6501d5bc3836529e970ec9a90'
if hashlib.sha256(Path(source).read_bytes()).hexdigest()!=expected:
 raise ValueError('Unexpected E3 source PDF')
r=PdfReader(source); w=PdfWriter(); w.clone_document_from_reader(r)
assert len(w.pages)==4
for n,p in enumerate(w.pages,1):
 c=ContentStream(p.get_contents(),w); ops=c.operations; out=[]; i=0; removed=0
 while i<len(ops):
  a,op=ops[i]
  if op != b'BT': out.append((a,op));i+=1;continue
  end=i+1
  while end<len(ops) and ops[end][1]!=b'ET': end+=1
  if end>=len(ops): raise ValueError('unterminated text object')
  block=ops[i:end+1]; matches=[x for x,k in block if k==b'Tm' and len(x)==6 and 277<float(x[4])<324 and 29<float(x[5])<38]
  if matches:
   removed+=sum(1 for x,k in block if k in (b'Tj',b'TJ',b"'",b'"'))
   block=[(x,k) for x,k in block if k not in (b'Tj',b'TJ',b"'",b'"')]
  out.extend(block); i=end+1
 if removed<3: raise ValueError('footer not identified on page '+str(n))
 print('page',n,'removed text operators',removed); c.operations=out; p[NameObject('/Contents')]=w._add_object(c)
w.write(target)
with pdfplumber.open(target) as check:
 for i,p in enumerate(check.pages,1):
  words=[x['text'] for x in p.extract_words() if 275<x['x0']<326 and 799<x['top']<815]
  if words: raise ValueError('footer text remains '+str(i)+' '+repr(words))
print('footer text absent on all four pages')
