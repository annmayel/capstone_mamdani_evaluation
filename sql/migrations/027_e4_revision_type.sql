-- Apply after migration 026. Existing items remain required corrections.
ALTER TABLE `e4_revisions`
  ADD COLUMN `revision_type` ENUM('required','optional') NOT NULL DEFAULT 'required';
