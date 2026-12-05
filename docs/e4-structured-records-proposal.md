# E4 structured continuation proposal

This is a design proposal only, not a migration. The official source wording, access policy, and signature policy still require verification. Migration 028's private free-text fields remain separate and are not substitutes for these records.

- `e4_examinations`: stable ID, E4 record ID, appointed evaluator ID, member/role snapshot, private record and timestamps. Enforce that evaluator belongs to the specific E4 panel; do not use a mutable project-level association as historical evidence.
- `e4_examination_qa`: stable ID, examination ID, ordered question and response, with private-by-default visibility. Validate parent ownership server-side and preserve IDs when editing.
- `e4_evidence_items`: stable ID, E4 ID, criterion/claim, evidence reference or version, finding/action and explicit visibility. References are not proof of document authenticity; enforce any file permissions separately.
- `e4_revision_routes`: stable ID, E4 ID, existing revision ID, evidence reference, assigned verifier identity, optional deadline, routing decision and reasons. Enforce that the revision belongs to the same E4. Required/optional classification remains on the existing revision rather than being duplicated. Apply explicit visibility to student-facing routing fields.
- `e4_acknowledgements`: stable ID, E4 ID, participant role and identity, recorded date and mechanism/status. A typed name is an identification or acknowledgement only; it must not be represented as a verified signature. Actual signature verification requires a separately supported mechanism and policy.

Use additive migrations, appropriate foreign keys and uniqueness, transactions, ownership checks, and a release snapshot or immutable release linkage for historical accuracy. Establish disclosure rules for individual panel scores and continuation material before exposing them to students. Test draft edits, release races, private-data exclusion, rollback and existing-data upgrades in an independently isolated database. No schema changes have been applied.
