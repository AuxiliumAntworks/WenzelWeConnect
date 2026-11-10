-- Nutzerentscheidung 09.11.2026: ein Mandant je Benutzer. Global-Mind-Zweitmitgliedschaften der Wenzel-Benutzer
-- w.moritz@wenzel-logistics.com (1), mpink (3), agoedl (5), jkaltzin (6) deaktivieren. Startmandant aller vier ist Wenzel;
-- keine Global-Mind-Rollen/Ausnahmen vorhanden (lesend geprüft). Erst NACH dem Upload ausführen.
-- Rücknahme: ../WeConnect-Sicherungen/20261109-benutzer-ein-mandant/ruecknahme-mitgliedschaften.sql
INSERT INTO tenant_membership_audit(tenant_id,user_id,actor_id,before_values,after_values)
SELECT m.tenant_id,m.user_id,15,
       JSON_OBJECT('status',m.status,'revision',m.revision,'roles',JSON_ARRAY()),
       JSON_OBJECT('status','disabled','revision',m.revision+1,'roles',JSON_ARRAY(),'grund','Ein Mandant je Benutzer (09.11.2026), per SQL')
  FROM user_tenant_memberships m
 WHERE m.tenant_id=2 AND m.user_id IN (1,3,5,6) AND m.status='active';
UPDATE user_tenant_memberships SET status='disabled',revision=revision+1
 WHERE tenant_id=2 AND user_id IN (1,3,5,6) AND status='active';
-- Kontrolle: erwartet keine Zeile
SELECT user_id,COUNT(*) aktive_mandanten FROM user_tenant_memberships WHERE status='active' GROUP BY user_id HAVING COUNT(*)>1;
