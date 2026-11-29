// Reconstruct the feedback table from PDF text positions, not extraction order.
const normalize = text => text.replace(/\s+/g, '');
export function feedbackRows(items) {
  const column = items.filter(item => item.str && item.transform[4] >= 60 && item.transform[4] < 110 && item.transform[5] < 710 && item.transform[5] > 150)
    .sort((a, b) => b.transform[5] - a.transform[5] || a.transform[4] - b.transform[4]);
  const groups = [];
  for (const item of column) {
    const previous = groups.at(-1);
    if (!previous || previous.bottom - item.transform[5] > 20) groups.push({items:[item], top:item.transform[5], bottom:item.transform[5]});
    else { previous.items.push(item); previous.bottom = item.transform[5]; }
  }
  // Exclude only known form headings, not arbitrary non-matching codes: an
  // unexpected or malformed feedback code must still make the test fail.
  const feedbackGroups = groups.filter(group => {
    const text = normalize(group.items.map(item => item.str).join('')).toUpperCase();
    return !text.startsWith('COLLEGEOFENGINEERING') && !text.startsWith('PART3:REVISIONS/COMMENTS') && text !== 'ITEMCODE';
  });
  return feedbackGroups.map((group, index) => {
    const code = normalize(group.items.map(item => item.str).join(''));
    const bottom = index + 1 < feedbackGroups.length ? feedbackGroups[index + 1].top + 4 : 150;
    const comment = items.filter(item => item.str && item.transform[4] >= 110 && item.transform[5] <= group.top + 4 && item.transform[5] > bottom)
      .sort((a, b) => b.transform[5] - a.transform[5] || a.transform[4] - b.transform[4]).map(item => item.str).join('');
    return {code, comment:normalize(comment)};
  });
}
export function assertFeedbackRows(items, expected) {
  const actual = feedbackRows(items);
  if (actual.length !== expected.length) throw new Error(`Expected ${expected.length} feedback rows, found ${actual.length}: ${JSON.stringify(actual)}`);
  for (let i = 0; i < expected.length; i++) {
    const [code, comment] = expected[i];
    if (actual[i].code !== code || !actual[i].comment.includes(normalize(comment))) throw new Error(`Incorrect feedback row ${i + 1}: expected ${code} / ${comment}, got ${JSON.stringify(actual[i])}`);
  }
}
