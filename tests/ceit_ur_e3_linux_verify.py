#!/usr/bin/env python3
"""Inspect synthetic Linux-generated PDFs with Poppler; PNGs still need human review."""
import re
import shutil
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET
from pathlib import Path

root = Path(sys.argv[1]).resolve()
review = root / 'review'
review.mkdir(exist_ok=True)
codes = ['FR1.1','FR1.2','FR1.3','FR1.4','ARC2.1','ARC2.2','ARC2.3',
         'DP3.1','DP3.2','PMD4.1','PMD4.2','PMD4.3']
names = ['original', 'short', 'long', 'distinct-scores'] + [f'verdict-{x}' for x in (25,55,70,85,98)]

def words(pdf):
    data = subprocess.check_output(['pdftotext', '-bbox-layout', str(pdf), '-'])
    document = ET.fromstring(data)
    pages = []
    for page in document.findall('.//{http://www.w3.org/1999/xhtml}page'):
        entries = [(w.text or '', float(w.attrib['xMin']), float(w.attrib['yMin']),
                    float(w.attrib['xMax']), float(w.attrib['yMax']))
                   for w in page.findall('.//{http://www.w3.org/1999/xhtml}word')]
        pages.append((float(page.attrib['width']), float(page.attrib['height']), entries))
    return pages

def gray_page(pdf, page_number):
    with tempfile.TemporaryDirectory() as d:
        prefix = str(Path(d) / 'page')
        subprocess.run(['pdftoppm','-f',str(page_number),'-l',str(page_number),
                        '-singlefile','-gray','-r','144',str(pdf),prefix],check=True,
                       stdout=subprocess.DEVNULL)
        data = (Path(prefix+'.pgm')).read_bytes()
    match = re.match(rb'P5\s+(?:\#[^\n]*\s+)*(\d+)\s+(\d+)\s+(\d+)\s', data)
    if not match or int(match.group(3)) != 255:
        raise AssertionError('Unsupported PGM raster')
    width,height = int(match.group(1)),int(match.group(2))
    pixels = data[match.end():]
    if len(pixels) != width*height:
        raise AssertionError('Incomplete PGM raster')
    return width,height,pixels

def verify_score_rows(pdf, expected_scores=None):
    maxima = [5,20,20,5,5,10,5,5,5,5,10,5]
    expected_scores = expected_scores or [(index+1)/4 for index in range(len(codes))]
    pages = words(pdf)
    rasters = [gray_page(pdf,1),gray_page(pdf,2)]
    for index,code in enumerate(codes):
        hits=[(p,entry) for p,(_,_,entries) in enumerate(pages[:2]) for entry in entries if entry[0]==code]
        if len(hits)!=1:
            raise AssertionError(f'{code}: criterion label is missing or duplicated')
        p,entry=hits[0]; width,height,entries=pages[p]; rw,rh,pixels=rasters[p]
        center=int(((entry[2]+entry[4])/2)/height*rh)
        # Locate actual horizontal table borders; reject if ambiguous or missing.
        start,end=int(rw*.10),int(rw*.90)
        def border(y):
            return sum(pixels[y*rw+x]<100 for x in range(start,end)) > (end-start)*.65
        above=next((y for y in range(center-1,max(0,center-int(rh*.12)),-1) if border(y)),None)
        below=next((y for y in range(center+1,min(rh,center+int(rh*.12))) if border(y)),None)
        if above is None or below is None:
            raise AssertionError(f'{code}: could not locate rubric row borders')
        ymin,ymax=above/rh*height,below/rh*height
        row=[w for w in entries if ymin <= (w[2]+w[4])/2 <= ymax]
        score=[]
        for text,x1,y1,x2,y2 in row:
            if x1<width*.78: continue
            try: score.append(float(text))
            except ValueError: pass
        expected=expected_scores[index]
        if len(score)!=1 or abs(score[0]-expected)>0.001:
            raise AssertionError(f'{code}: wrong or duplicated score in score column: {score}')
        description=' '.join(w[0] for w in row if width*.16 <= w[1] < width*.78)
        if not re.search(r'\[\s*'+str(maxima[index])+r'\s*pts?\s*\.?\s*\]',description,re.I):
            raise AssertionError(f'{code}: maximum points not found in its row')

def verify_verdict_marks(original, files):
    width,height,blank=gray_page(original,2)
    def checkbox_positions(pdf):
        page_width,page_height,entries=words(pdf)[1]
        boxes=[(x1,y1,x2,y2,text) for text,x1,y1,x2,y2 in entries
               if text in ('☐','☒') and page_width*.07 < x1 < page_width*.15
               and page_height*.35 < y1 < page_height*.8]
        boxes.sort(key=lambda box: box[1])
        if len(boxes)!=5:
            raise AssertionError(f'{pdf}: expected exactly five verdict checkboxes, got {len(boxes)}')
        return [(round(x1/page_width*width),round(y1/page_height*height),
                 round(x2/page_width*width),round(y2/page_height*height),text)
                for x1,y1,x2,y2,text in boxes]
    reference=checkbox_positions(original)
    if any(box[4]!='☐' for box in reference):
        raise AssertionError('Original verdict checkboxes must all be empty')
    for score,selected in [(98,0),(85,1),(70,2),(55,3),(25,4)]:
        rw,rh,current=gray_page(files[score],2)
        if (rw,rh)!=(width,height): raise AssertionError('Verdict page dimensions changed')
        positions=checkbox_positions(files[score])
        changes=[]
        for ref,box in zip(reference,positions):
            ax,ay,ax2,ay2,_=ref; bx,by,bx2,by2,_=box
            if abs((ax2-ax)-(bx2-bx))>2 or abs((ay2-ay)-(by2-by))>2:
                raise AssertionError(f'verdict {score}: checkbox dimensions changed')
            # Compare aligned interiors, excluding the printed checkbox border.
            # A one-pixel registration tolerance compensates for rasterization
            # of fractional PDF coordinates without moving to another row.
            inset=4
            if bx2-bx<=2*inset or by2-by<=2*inset:
                raise AssertionError('Checkbox is too small to inspect')
            dx,dy=bx-ax,by-ay
            changes.append(min(sum(blank[(y-dy-sy)*width+(x-dx-sx)]-current[y*width+x]>80
                                   for y in range(by+inset,by2-inset)
                                   for x in range(bx+inset,bx2-inset))
                               for sy in (-1,0,1) for sx in (-1,0,1)))
        if changes[selected]<4 or any(n>=4 for i,n in enumerate(changes) if i!=selected):
            raise AssertionError(f'verdict {score}: missing, misplaced or multiple marks: {changes}')
for name in names:
    pdf = root / f'{name}.pdf'
    if not pdf.read_bytes().startswith(b'%PDF-'):
        raise AssertionError(f'{name}: invalid PDF signature')
    info = subprocess.check_output(['pdfinfo', str(pdf)], text=True)
    metadata = subprocess.check_output(['pdfinfo', '-meta', str(pdf)], text=True)
    author = re.search(r'^Author:[ \t]*(.*)$', info, re.M)
    if (author and author.group(1).strip()) or re.search(r'[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}',info+'\n'+metadata):
        raise AssertionError(f'{name}: identifying PDF metadata found')
    count = int(re.search(r'^Pages:\s*(\d+)', info, re.M).group(1))
    text = subprocess.check_output(['pdftotext', '-layout', '-enc', 'UTF-8', str(pdf), '-'], text=True)
    pages = text.split('\f')
    if len(pages[-1].strip()) == 0:
        pages.pop()
    if len(pages) != count:
        raise AssertionError(f'{name}: text extraction page count differs')
    expected_pages = 4 if name == 'original' else (9 if name == 'long' else 3)
    if count != expected_pages:
        raise AssertionError(f'{name}: expected {expected_pages} pages, got {count}')
    for code in codes:
        if code not in text:
            raise AssertionError(f'{name}: missing rubric code {code}')
    if name == 'short':
        for code in codes:
            pattern = re.escape(code) + r'\s+Feedback\s+' + re.escape(code)
            if not re.search(pattern, text):
                raise AssertionError(f'short: missing or mismatched feedback for {code}')
    if name == 'long':
        for code in codes[1:]:
            if not re.search(r'Item Code:\s*'+re.escape(code)+r'\s+Feedback\s+'+re.escape(code), text):
                raise AssertionError(f'long: missing or mismatched feedback for {code}')
        if text.count('E3LONGWORD') != 2000:
            raise AssertionError(f'long: expected 2000 words, got {text.count("E3LONGWORD")}')
        long_pages=[p for p in pages if 'E3LONGWORD' in p]
        if len(long_pages)<2:
            raise AssertionError('long: a single comment did not span pages')
        for page in long_pages:
            for marker in ('Item Code: FR1.1','Project: Synthetic Linux Project','Evaluator: Synthetic Evaluator'):
                if marker not in page:
                    raise AssertionError(f'long: continuation missing {marker}')
    if name.startswith('verdict-'):
        score=int(name.split('-')[1])
        if f'{score:.2f}' not in text:
            raise AssertionError(f'{name}: total missing')
    # Only metadata-checked documents are copied to the upload directory.
    subprocess.run(['pdftoppm','-png','-r','110',str(pdf),str(review/name)],check=True,
                   stdout=subprocess.DEVNULL)
    for page in range(1,count+1):
        # Poppler zero-pads to the width of the page count.
        image=review / f'{name}-{page:0{len(str(count))}d}.png'
        if not image.is_file() or image.stat().st_size==0:
            raise AssertionError(f'{name}: missing rendered page {page}')
    shutil.copy2(pdf,review / pdf.name)
    print(f'{name}: {count} pages; text checks passed; rendered for visual review')
verify_score_rows(root/'distinct-scores.pdf')
verdict_files={s:root/f'verdict-{s}.pdf' for s in (25,55,70,85,98)}
verify_verdict_marks(root/'original.pdf',verdict_files)
swapped_scores=[(index+1)/4 for index in range(len(codes))]
swapped_scores[0],swapped_scores[1]=swapped_scores[1],swapped_scores[0]
try: verify_score_rows(root/'distinct-scores.pdf',swapped_scores)
except AssertionError: pass
else: raise AssertionError('Score checker failed to reject swapped criterion scores')
wrong_verdicts=dict(verdict_files);wrong_verdicts[25],wrong_verdicts[55]=wrong_verdicts[55],wrong_verdicts[25]
try: verify_verdict_marks(root/'original.pdf',wrong_verdicts)
except AssertionError: pass
else: raise AssertionError('Verdict checker failed to reject a misplaced mark')
missing_verdict=dict(verdict_files);missing_verdict[25]=root/'original.pdf'
try: verify_verdict_marks(root/'original.pdf',missing_verdict)
except AssertionError: pass
else: raise AssertionError('Verdict checker failed to reject a missing mark')
print('PDF-level score positions and verdict-mark pixel comparisons passed')
print('Rendered PNGs require human inspection, including verdict checkboxes and clipping.')
