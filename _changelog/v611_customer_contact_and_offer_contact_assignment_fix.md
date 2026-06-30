# v611 – Ansprechpartner speichern und Angebotszuordnung

- HY093 beim Bearbeiten von Kundenansprechpartnern behoben.
- Update- und Insert-Parameter für `customer_contacts` strikt getrennt.
- ID eines neu angelegten Angebots wird nach dem Insert über die eindeutige Angebotsnummer verifiziert.
- Nachgelagerte Zuordnung von Innen-/Außendienst verwendet dadurch die tatsächliche Angebots-ID.
