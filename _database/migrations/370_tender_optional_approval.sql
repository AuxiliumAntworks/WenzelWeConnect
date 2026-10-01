-- Extend the existing package-round storage with an explicitly unreviewed state.
-- No historical approvals or decisions are changed.
ALTER TABLE tenant_tender_approvals
 DROP CONSTRAINT IF EXISTS mode,
 DROP CONSTRAINT IF EXISTS status,
 DROP CONSTRAINT IF EXISTS ck_tender_approval_mode,
 DROP CONSTRAINT IF EXISTS ck_tender_approval_status,
 MODIFY mode VARCHAR(4) NOT NULL,
 MODIFY status VARCHAR(10) NOT NULL DEFAULT 'pending',
 ADD CONSTRAINT ck_tender_approval_mode CHECK (mode IN ('all','any','none')),
 ADD CONSTRAINT ck_tender_approval_status CHECK (
   (mode='none' AND status='prepared') OR
   (mode IN ('all','any') AND status IN ('pending','approved','rejected'))
 );
