# Official CEIT-UR-E4: field-by-field comparison

Reviewed the five rendered pages of the supplied `CEIT-UR-E4-Final-Consolidated-Verdict.docx.pdf` and the five existing `tmp/e4-pdf-isolated-74e1/final-render-normal/page-*.png` synthetic student-PDF pages. The application generator and isolated generator copies had matching SHA-256 hashes when checked before the privacy correction. After that correction, a fresh synthetic PDF using the updated generator produced five pages, rendered to `review-privacy-pages-20261204/`, and all five were inspected. The private signature marker was absent from all extracted pages. The synthetic fixtures are not real submissions and do not exercise the download route's gate-label mapping. Editor/preview observations below are source review, not browser or database tests. The official source contains example entries; none should be treated as application data. The internal Chairperson record and student-facing PDF have different disclosure requirements.

## Page 1 — identification, gates and scoring

| Official field | Chairperson editor / saved preview | Student PDF and remaining difference |
|---|---|---|
| Programme, date and scheduled time | No dedicated E4 authoring fields; project title is shown. | Programme blank; actual times appear separately. Historical programme/schedule mapping is not established. |
| Project title | Loaded from the project. | Title is passed. It is not a release-time project-title snapshot. |
| Title as approved, if changed | No dedicated saved field. | Blank; no value is invented. |
| Proponents and adviser | No participant-specific E4 authoring fields. | Blank; authorized historical mapping is unresolved. |
| Chairperson gate-record statement | Official statement displayed alongside Gate Check; confirmations and evidence are authored separately. | The official statement and placement are not reproduced. Typed names do not verify signatures. |
| Six gate requirements and confirmation | All six labeled checkboxes plus private evidence; student summary and sharing choice are separate. | Only shared gates are passed. The route maps requirement labels; the inspected synthetic fixture did not provide labels. The official requirement/confirmed grid differs. |
| Venue and actual hearing start/end | Authored and saved; invalid times and end-before-start are rejected. | Values passed; combined hearing row instead of official placement. |
| Three evaluator roles, names, individual verdicts, scores and average | Readiness displays submitted E3 records; released panel uses stored snapshots and reports inconsistencies. | Three role positions are blank and only consolidated values are passed. Individual disclosure is unresolved and must not be inferred from the official template. |
| Final calculated average / Part 3 instruction | Saved average and verdict shown. Essential-outcome and band-departure authority are not fully authored. | Score shown; official Part 3 instruction and heading/placement differ. |

## Page 2 — verdict and Part 4

| Official field | Chairperson editor / saved preview | Student PDF and remaining difference |
|---|---|---|
| Five verdict choices and score bands | Uses existing E3-derived band mapping and saved score. | Five bands appear, but the official checkbox/verdict/score/explanation table and full descriptions are not reproduced. Minor, major, re-defense and failed descriptions are shortened; external-disruption and misconduct statements are omitted. |
| Part 4 instructions | Revision rows have stable IDs and type/visibility/due-date controls. | A three-column grid starts on this section. The official consolidation and E5 instructions are absent. |
| Item code, revision/comment/recommendation, due | Saved row-level revisions; optional/required and sharing supported. | Shared rows only, with item code, classification and due date. The official grid has larger fixed rows and different typography. |

## Page 3 — Part 4 continuation

| Official field | Chairperson editor / saved preview | Student PDF and remaining difference |
|---|---|---|
| Continuation of the three-column revision grid | Same saved revision records as Part 4; no dedicated page-oriented editor. | A continuation grid exists but is compact, repeats headings, and does not match the official full-page fixed grid. Long rows use labeled overflow and repeated references; the normal fixture does not test long-row clipping. |

## Page 4 — Part 4 continuation and hearing record

| Official field | Chairperson editor / saved preview | Student PDF and remaining difference |
|---|---|---|
| Upper Part 4 grid | Same revision records. | Continuation grid appears before hearing, but has compact rows rather than official large fixed cells. |
| Project / hearing / pack version | Private hearing text and 028 continuation notes exist; no dedicated structured pack-version field. | Blank pack field; the student hearing summary is separate. |
| Private session start/end, adviser withdrawal/return, recorder/minutes | No dedicated structured fields; private free text only. | Blank, preserving private-session information. |
| Essential outcome / disposition and basis | No dedicated structured outcome/basis authoring flow. | Blank. |
| Criterion/claim, evidence/version/check, finding/action | 028 offers private free text, not structured evidence rows. | A textual header is shown, not the official three-column evidence table; private evidence is excluded. |

## Page 5 — examination, routing and acknowledgements

| Official field | Chairperson editor / saved preview | Student PDF and remaining difference |
|---|---|---|
| Continuation evidence table | No structured criterion/evidence/finding rows. | Not reproduced as official continuation cells. |
| Member-specific Q&A record | 028 provides private free-text examination/questions, not member-linked records. | Blank; private information is withheld. |
| Part 4 item IDs and routing: required/optional, evidence, verifier, deadline, reasons | Revisions retain IDs, type and due date; 028 private routing is free text. No structured per-revision verifier/evidence/decision link. | Shared revision information appears on earlier pages; routing fields remain blank. |
| Essential-outcome departure instruction | No full departure-authoring workflow; 026 has departure columns. | Placeholder rather than the complete official statement. |
| Proponents, adviser, Chairperson and two member signature/date positions | One typed signatory name/title; no verified signature or participant acknowledgement mechanism. | Position labels are blank; the inspected earlier fixture showed a recorded Chairperson name, which is now withheld from student output. The new synthetic page 5 shows the position blank. Official acknowledgement paragraphs and signing-line layout differ. |

## Cross-page visual differences and policy boundaries

The Chairperson editor and saved preview use internal E4 data, including private records and panel snapshots. Student results and PDFs use a separate released-record projection: consolidated scores, the designated student hearing summary, and explicitly shared gate summaries and revisions. Typed Chairperson name/title, private deliberation and gate evidence, and evaluator identities, individual scores and verdicts are excluded. Signature positions in the student PDF remain blank; typed identification does not verify a signature.

Sharing is not automatic redaction: student-visible hearing and gate summaries and revisions are free text and are not automatically checked for names or private information. Authors must review what they choose to share.

The source uses institutional headers on pages 1 and 4, green headings, fixed-height grids and page-specific footers. The synthetic PDF uses black headings, compact rows, repeated section headers, extra whitespace, and different page numbering. Do not invent or add institutional marks. The existing long-fixture renderings and past inspection do not establish a new visual test in this review or prove every extreme input fits without clipping.

Student disclosure of individual panel identities, verdicts, scores, private gate evidence and private hearing/examination material remains unresolved. The source form shows fields but is not, on its own, an authorization for student disclosure. Participant signature verification and the Chairperson's project-specific scope also require institutional decisions. Migration 028 is unapplied/unverified; a source definition is not proof of a deployed column.

## Dashboard change separation

`dean/dashboard.php` has separate diff locations: evaluator-workspace helper/guard at the top and evaluator link under Main; the E4 link under Capstone Management and the E4 iframe section are separate additions. A future evaluator-only commit can select the helper/guard and evaluator-link hunks while excluding both E4 additions, together with the evaluator-workspace source and tests. No hunks were staged and no dashboard behavior was changed in this review. The two features still share the tracked dashboard file, so whole-file staging would include both.
