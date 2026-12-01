#!/usr/bin/env python3
"""Test the real verdict comparator with shifted synthetic checkbox rasters."""
import ast
from pathlib import Path

source = Path(__file__).with_name('ceit_ur_e3_linux_verify.py').read_text(encoding='utf-8')
tree = ast.parse(source)
function = next(node for node in tree.body if isinstance(node, ast.FunctionDef) and node.name == 'verify_verdict_marks')
namespace = {}
exec(compile(ast.Module(body=[function], type_ignores=[]), '<verdict comparator>', 'exec'), namespace)
verify = namespace['verify_verdict_marks']
width = height = 1000
scores = (98, 85, 70, 55, 25)
blank = bytes([255]) * (width * height)
images = {'original': blank}
selected = dict(zip(scores, range(5)))

def boxes(name):
    shift = 0 if name == 'original' else 20
    return [(100, 400 + shift + i * 45, 120, 420 + shift + i * 45) for i in range(5)]

def make_image(name, rows):
    image = bytearray(blank)
    for row in rows:
        x1, y1, _, _ = boxes(name)[row]
        for y in range(y1 + 7, y1 + 13):
            for x in range(x1 + 7, x1 + 13):
                image[y * width + x] = 0
    return bytes(image)

for score, row in selected.items():
    images[str(score)] = make_image(str(score), [row])

def words(name):
    return [(width, height, []), (width, height,
            [('☐', *box) for box in boxes(name)])]

namespace.update(words=words, gray_page=lambda name, page: (width, height, images[name]))
files = {score: str(score) for score in scores}
verify('original', files)
for name, changes in [('missing', []), ('extra', [0, 1]), ('wrong', [1])]:
    images['98'] = make_image('98', changes)
    try:
        verify('original', files)
    except AssertionError:
        pass
    else:
        raise AssertionError(f'{name} mark was not rejected')
images['98'] = make_image('98', [0])
print('ceit_ur_e3_verdict_marks: valid shifted rows pass; missing, extra and wrong marks rejected')
