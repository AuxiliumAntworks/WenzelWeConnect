# v452 Customer Create Redirect Real ID Fix

## Behoben
- Nach erfolgreicher Kundenanlage wurde teilweise auf `/admin/customers/show?id=<falsche_id>` weitergeleitet.
- Ursache: Der Audit-/ChangeLog-Wrapper kann `lastInsertId()` nach dem Kunden-INSERT auf einen Audit-/ChangeLog-Datensatz verschieben.
- Die echte Kunden-ID wird jetzt zuerst über die eindeutige `main_customer_number`, danach über geprüfte Fallbacks aufgelöst.
- Systemnummern SN/TL werden dadurch wieder dem tatsächlich neu angelegten Kunden zugeordnet.
- Falls keine sichere ID ermittelt werden kann, wird nicht mehr blind auf eine falsche Detailseite weitergeleitet.
