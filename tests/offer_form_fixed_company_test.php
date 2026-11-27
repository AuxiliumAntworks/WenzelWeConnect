<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026 (feste Mandantenzuteilung): Ist für den Angebotsweg genau ein anbietendes Unternehmen
// zulässig, entfällt im Angebotsformular der Schritt „Anbietendes Unternehmen wählen“. Das Unternehmen wird als
// verstecktes Feld übertragen, (Stand 26.11.2026: ohne Schrittnummer, Abschnitt „Angebotsdaten“). Bei mehreren Unternehmen (oder einem bestehenden
// Angebot mit abweichender/inaktiver Firma) bleibt die bisherige Auswahl unverändert. Rein lesende Quelltextprüfung.
$root = dirname(__DIR__);
function fixedCompanyCheck(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$service = (string)file_get_contents($root.'/app/Services/OfferFormDataService.php');
$form = (string)file_get_contents($root.'/app/Views/offers/form.php');

// Service: a new offer uses the only permitted company (after the tenant filter, so both paths are covered).
$preset = "if(\$offerId<=0&&count(\$offerCompanies)===1)\$offer['offer_company_id']=(int)\$offerCompanies[0]['id'];";
fixedCompanyCheck(str_contains($service, $preset), 'Neues Angebot übernimmt das einzige zulässige Unternehmen');
fixedCompanyCheck(strpos($service, $preset) > strpos($service, "\$offerCompanies=\$resource->filter(\$tenantId,'company',\$offerCompanies);"), 'Vorbelegung erst nach dem Mandantenfilter');

// View: condition, hidden field, unchanged selection otherwise, renumbered recipient step.
fixedCompanyCheck(str_contains($form, "\$fixedOfferCompany=count(\$offerCompanies)===1&&(int)(\$offer['offer_company_id']??0)===(int)\$offerCompanies[0]['id']?\$offerCompanies[0]:null;"), 'Bedingung: genau ein Unternehmen und dieses ist am Angebot gesetzt');
fixedCompanyCheck(str_contains($form, "echo '<input type=\"hidden\" name=\"offer_company_id\" value=\"'.(int)\$fixedOfferCompany['id'].'\">';"), 'Verstecktes Firmenfeld');
$hidden = strpos($form, 'name="offer_company_id" value="');
$formOpen = strpos($form, 'id="offer-form"');
fixedCompanyCheck($formOpen !== false && $hidden > $formOpen, 'Verstecktes Firmenfeld liegt innerhalb des Angebotsformulars');
$else = strpos($form, '} else {', $hidden);
$section = strpos($form, 'w-offer-company-field', $hidden);
$sectionEnd = strpos($form, "Wenzel Logistics.')).'</div></div>';\n    }", $hidden);
fixedCompanyCheck($else !== false && $section > $else && $sectionEnd > $section, 'Bisherige Auswahl bleibt im else-Zweig vollständig erhalten');
fixedCompanyCheck(str_contains($form, '<label for="offer-company-select">Anbietendes Unternehmen') && str_contains($form, 'id="offer-company-select" required'), 'Auswahl bei mehreren Unternehmen unverändert');
// Nutzerauftrag 26.11.2026: Schrittnummerierung entfällt; Auswahl steht im Abschnitt „Angebotsdaten“ vor „Unternehmen“.
fixedCompanyCheck(strpos($form, "\$offerSectionOpen('Angebotsdaten'") < $hidden && $hidden < strpos($form, "\$offerSectionOpen('Unternehmen'"), 'Anbietendes Unternehmen in Angebotsdaten vor Unternehmen');
fixedCompanyCheck(str_contains($form, "if(!\$id&&empty(\$tenantId))\$offer['offer_number']=(string)(\$fixedOfferCompany['number_preview']??\$offer['offer_number']);"), 'Nummernvorschau ohne Auswahlskript (bisheriger Wenzel-Weg)');

// Simulated decision table for the view condition.
$decide = static fn(array $companies, int $selected): bool => count($companies) === 1 && $selected === (int)$companies[0]['id'];
fixedCompanyCheck($decide([['id' => 1]], 1), 'Ein Unternehmen, gesetzt → ohne Auswahl');
fixedCompanyCheck(!$decide([['id' => 1], ['id' => 2]], 1), 'Zwei Unternehmen → Auswahl');
fixedCompanyCheck(!$decide([['id' => 1]], 3), 'Bestehendes Angebot mit abweichender Firma → Auswahl');
fixedCompanyCheck(!$decide([], 0), 'Kein Unternehmen → bisherige (leere) Auswahl mit Pflichtprüfung');
echo "offer_form_fixed_company_test OK\n";
