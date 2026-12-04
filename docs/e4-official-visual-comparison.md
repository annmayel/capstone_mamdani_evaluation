# E4 official source and visual comparison

Status: the official PDF and a short synthetic PDF were rendered and visually inspected on 2026-12-04. A later inspection on the same date covered nine synthetic fixtures, including long content, after the three-column Part 4 update described below. These observations do not prove fidelity or correctness for every input.

The reference was the supplied `CEIT-UR-E4-Final-Consolidated-Verdict.docx.pdf` in the reviewer's Downloads folder. The regenerated synthetic PDF was `tmp/e4-pdf-isolated-74e1/synthetic-e4.pdf`. Rendered page images and extracted text were in `rendered-official/` and `rendered-synthetic/` beneath that workspace, which is not part of the commit. Both PDFs have five pages for this fixture. The official source contains prefilled example text, not actual system data.

The renderer is PDF.js 4.10.38 with `@napi-rs/canvas` 0.1.80, installed only in the isolated workspace. The official source produced a `TT: undefined function: 32` warning, so font rendering may differ from other viewers. An initial render omitted Helvetica glyphs; both PDFs were rerendered with bundled standard fonts and the final images inspected.

The existing [field map](e4-pdf-field-mapping.md) records database availability. The table reflects the current source and the recorded visual observations; it does not establish database behavior.

## Field-by-field findings

| Official field / section | Current output | Data availability, missing implementation and disclosure |
|---|---|---|
| Page 1 institutional header, title and document identifier | Plain black title, no official letterhead. | Generator does not use the reference template; do not invent logos. |
| Page 1 programme, date/time, title, approved title, proponents/adviser | Title printed; programme, approved title and participants blank; actual times in a separate row. | Title and actual times are supplied; historical programme, approved-title and participant mapping are incomplete. |
| Page 1 Chairperson gate-record statement | Missing. | It references signed E3 receipt, attendance and adviser withdrawal. No electronic signature verification is implemented. |
| Page 1 six Gate Check requirements and confirmed column | Six generic gate rows with synthetic confirmations; not the source's separate requirement/confirmed grid. | Download maps only shared gate keys to labels; this fixture did not provide labels. Private evidence and unshared statuses remain restricted. |
| Page 1 venue / actual start / actual end | Venue and combined start/end shown. | Saved E4 fields are passed; official table placement differs. |
| Page 1 Part 2: three scoring rows, roles, evaluator names, verdicts, scores and average | Three blank role positions and consolidated average are shown; the official evaluator table is not reproduced. | Released snapshots exist but student disclosure of individual identities, verdicts and scores is unresolved; no live-E3 fallback. |
| Page 1 Part 3 calculated average and essential-outcome/departure instruction | Final score shown; official section heading and instruction absent. | Score saved; structured essential-outcome authority and reasons are incomplete. |
| Page 2 verdict categories, score bands, descriptions and checkboxes | Five bands with shortened descriptions in two-column rows; no checkboxes. | Verdict and score are stored. Exact official explanations and choice layout are not reproduced. |
| Page 2 Part 4 item code / revision / due table | A compact three-column grid begins after the verdict section. | Shared revision code, text and due date are passed; type is conditional on schema. The official fixed grid and instructions differ. |
| Page 3 continuation of the three-column Part 4 grid | A compact three-column continuation grid is present. | Shared revision data are available; official fixed-height continuation layout differs. |
| Page 4 upper continuation of Part 4 | A compact continuation grid appears before hearing information. | Long content can move hearing information to a continuation page; the official fixed grid differs. |
| Page 4 project/hearing/pack version, private session, adviser withdrawal/return, recorder/minutes, essential outcome | Blank placeholders and a separate student-visible hearing summary. | No dedicated structured fields are passed to student output; private deliberations must remain excluded. |
| Pages 4–5 criterion/claim, evidence/version/check and finding/action table | Text header in a two-column row; no three-column evidence grid or continuation. | Structured evidence records and disclosure policy are unresolved. |
| Page 5 member/Q&A record, Part 4 item routing, REQUIRED/OPTIONAL, evidence/verifier/deadline, routing/reasons | Blank placeholders. | No member-linked examination or structured revision-linked routing records are available. Private notes must not be exposed. |
| Page 5 essential-outcome departure statement | Blank placeholder instead of the official explanatory paragraph. | E4 has departure columns, but complete authoring and permitted disclosure are unresolved. |
| Page 5 Part 5 proponents, adviser and three panel signature/date rows; acknowledgements | Compact blank placeholder rows and typed-name explanation. | Only typed name/title stored. A typed name is not a verified signature; participant acknowledgement/signature mechanisms are missing. |

## Layout observations

### Part 4 update

Nine synthetic fixtures were rendered and all pages inspected after the three-column change: empty (5), normal (5), long revision (6), long title (6), long gate evidence (8), long hearing (8), missing optional fields (5), 50 revisions (7), and mixed classifications (5). The generated Part 4 now has item code, revision text/classification and due columns, starts on the verdict section, continues on the next official section and appears above the hearing section. Split revision segments repeat the item code with `(cont.)` and draw three bordered cells. This inspection uses synthetic data only and does not establish actual database behavior.

The output still differs materially from the official fixed-height grids: it uses compact, data-driven rows with one blank row in empty sections, repeats headers the original does not repeat, uses black rather than official green styling, and long content inserts extra physical pages before later official sections. A 50-item fixture moves the hearing content to a continuation page. The long title repeats in each official-section header and consumes substantial space. The short fixture shows aligned three-column borders; long-revision continuation shows repeated ID and borders. Visual review does not prove every Unicode string or extreme input is preserved, and student disclosure of individual panel data remains unresolved.

- The official form uses narrow margins, green section/table headings and institutional header/footer on pages 1 and 4. The synthetic output uses a repeated black title, no official header, and much more blank space.
- The official Part 4 grid spans page 2, all of page 3 and the top of page 4. The current generator starts a three-column grid on page 2, continues it on page 3 and places another grid before hearing information on page 4; row sizes and page flow differ.
- In the earlier short-fixture inspection, gate, verdict and revision rows had misaligned borders. The later nine-fixture inspection above followed changes to shared-height borders and observed aligned short rows and repeated references on the inspected long-revision continuation. It does not establish that all inputs render correctly.
- The earlier short fixture showed no obvious text overlap or page-edge clipping. The later inspection included long fixtures; extreme inputs and Unicode handling remain unverified.
- Both short documents show physical page numbers 1–5. Synthetic page numbering and footer differ from the source. The official Page 5 has distinct acknowledgement paragraphs and signing lines; synthetic rows do not reproduce them.

## Commands executed

The recorded sequence below is adapted to portable repository-relative paths; substitute the supplied source PDF path for `<official-pdf-path>`. It documents the earlier run and is not evidence that these adapted commands were executed in this review.

```powershell
npm.cmd install --prefix tmp\e4-pdf-isolated-74e1 --cache tmp\e4-pdf-isolated-74e1\npm-cache --no-save --ignore-scripts --no-package-lock pdfjs-dist@4.10.38 @napi-rs/canvas@0.1.80
Copy-Item -LiteralPath 'php\ceit_ur_e4_pdf.php' -Destination 'tmp\e4-pdf-isolated-74e1\ceit_ur_e4_pdf.php'
php tmp\e4-pdf-isolated-74e1\synthetic_fixture.php
node tmp\e4-pdf-isolated-74e1\render-pages.mjs '<official-pdf-path>' 'tmp\e4-pdf-isolated-74e1\rendered-official'
node tmp\e4-pdf-isolated-74e1\render-pages.mjs 'tmp\e4-pdf-isolated-74e1\synthetic-e4.pdf' 'tmp\e4-pdf-isolated-74e1\rendered-synthetic'
```

The first npm attempt failed with `EPERM` because the default cache was outside the workspace; the successful command used a workspace-local cache. Both final sets were rendered after the standard-font configuration was corrected. No database was accessed.
