# CEIT-UR-E3 synthetic PDF visual review

A successful automated run is not a visual-fidelity approval. Review the PNGs
and corresponding PDFs from the successful verification artifact against the
sanitized `original` sample, using the same Linux converter and fonts.

- [ ] Inspect every original and populated form page, including page order,
      branding, margins, footer, signature and date lines.
- [ ] Inspect page 2 of all five verdict PDFs; the marked checkbox is in the
      expected row and the other four boxes are empty.
- [ ] Inspect the `distinct-scores` rubric on pages 1 and 2: each Item Code has
      its expected unique score in the score column and official maximum.
- [ ] Inspect every continuation page, including all repeating Item Code,
      project and evaluator labels and the page numbers.
- [ ] Check comments, score cells, borders and logos for clipping, overlap,
      unexpected blank pages, wrapping and shifted page breaks.
- [ ] Confirm synthetic PDF metadata does not identify a real person before
      sharing any artifact outside the intended verification audience.

Record the workflow run, reviewer, date, page-specific issues, and result
separately. Failed-run artifacts are diagnostic and do not indicate a pass.
