<?php
declare(strict_types=1);
namespace App\Services;

/** Insertion metadata only: never resolve recipient data while opening an editor. */
final class EditorVariableCatalogService
{
    private const KEYS = [
        'lead' => 'lead.id lead.subject lead.type lead.status lead.url lead.admin_url lead.comment lead.change customer.name customer.number customer.contact_name customer.email offer.number responsible.name responsible.email user.name user.email user.phone user.mobile user.signature mandant.name',
        'offer-mail' => 'customer_salutation_formal customer_salutation_formal_comma offer.number offer.title offer.valid_until offer.valid_until_revocable offer.url offer.admin_url offer.portal_url customer.name customer.email customer.contact_name customer.briefanrede customer.letter_salutation customer.salutation_formal customer.salutation_formal_comma customer.salutation_short customer.lastname user.name user.email user.phone user.mobile user.signature company company.name company.website company.url company.address company.logo_url company.extra company.phone company.uid company.register company.court company.legal_notes company.certifications mandant.signatur.innendienst mandant.innendienst.signatur mandant.signature.processor mandant.signatur.aussendienst mandant.aussendienst.signatur mandant.signature.sales mandant_innendienst_name mandant_innendienst_funktion mandant_innendienst_email mandant_innendienst_telefon mandant_innendienst_mobil mandant_aussendienst_name mandant_aussendienst_funktion mandant_aussendienst_anrede mandant_aussendienst_nachname mandant_aussendienst_vorname mandant_aussendienst_email mandant_aussendienst_telefon mandant_aussendienst_mobil mandant.name',
        'introduction' => 'customer.name customer.number customer.city customer.url contact.name contact.first_name contact.last_name contact.email contact.position contact.department contact.salutation_formal contact.url user.name user.email user.phone user.mobile user.signature',
        'invitation' => 'user.name user.email user.phone user.mobile user.username invite.expires_days invite.link system.name',
        'price-request' => 'price_request.id price_request.number price_request.title price_request.type price_request.status price_request.route price_request.summary price_request.url price_request.reject_url customer.name offer.number offer.title offer.label created_by.name user.name user.email user.phone user.mobile',
        'document' => 'customer_briefanrede customer.briefanrede customer.name customer.name_addition customer.number customer.street customer.street_addition customer.zip customer.city customer.contact customer.contact_name customer.ansprechpartner contact.briefanrede contact.salutation_formal contact.name contact.title contact.first_name contact.last_name contact.email document.number document.title document.subject document.date document.place document.page_break page.break offer.number offer.title offer.project company.name company.sender_name company.sender_address user.name user.signature user.signatur',
        'tender-documents' => 'tender.id tender.title tender.name tender.status tender.deadline tender.admin_url customer.name customer.number customer.email customer.contact_name customer.salutation customer.salutation_formal contact.salutation_formal contact.salutation contact.title contact.first_name contact.last_name contact.name contact.email download.url download.expires_at documents.count documents.list user.name user.email user.phone user.mobile user.signature',
        'tender-request' => 'name ausschreibung kunde frist mandant.name',
        'cooperation-mail' => 'cooperation.number offer.number offer.title customer.name customer.salutation_formal user.name user.email mandant.name',
        'cooperation' => 'offer_number customer_name offer_title',
        'public-request' => 'request.token request.kind customer.name customer.contact_name customer.email customer.phone request.service',
        'newsletter' => 'vorname nachname firma email land sprache abteilung jahr absender absender_email absender_telefon absender_signatur user.phone user.mobile',
    ];

    public static function forMailField(string $field): array
    {
        $context = match ($field) {
            'cooperation_mail_body' => 'cooperation-mail',
            'offer_mail_default_body', 'offer_mail_link_body', 'offer_mail_internal_body', 'offer_mail_signature_text' => 'offer-mail',
            'offer_sales_sent_notice_body' => 'offer-sales',
            'lead_mail_internal_body', 'lead_mail_external_body', 'lead_responsible_update_body' => 'lead',
            'lead_introduction_body' => 'introduction',
            'user_invitation_mail_body' => 'invitation',
            'spot_price_request_mail_body' => 'price-request',
            'tender_final_documents_mail_body' => 'tender-documents',
            'tender_package_body', 'tender_package_notice' => 'tender-package',
            'tender_submission_mail_body' => 'tender-submission',
            'tender_approval_request_body' => 'tender-approval',
            'public_request_customer_body' => 'public-request',
            'offer_customer_reminder_body' => 'customer-reminder',
            'offer_sales_reminder_body' => 'sales-reminder',
            'offer_approval_request_body' => 'approval-request',
            'offer_approval_granted_body' => 'approval-granted',
            default => '',
        };
        return self::items($context);
    }

    public static function attributes(string|array $context): string
    {
        $items = is_array($context) ? $context : self::items($context);
        if (!$items) return '';
        return ' data-editor-variables="'.htmlspecialchars(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
    }

    public static function items(string $context): array
    {
        $items = self::baseItems($context);
        $tokens = array_column($items, 'token');
        foreach (['website','url'] as $key) {
            if (!in_array('{'.$key.'}', $tokens, true) || in_array('{company.'.$key.'}', $tokens, true)) continue;
            $items[] = ['token'=>'{company.'.$key.'}', 'label'=>$key === 'url' ? 'Website (URL)' : 'Website (Anzeigetext)', 'group'=>'Signatur', 'description'=>'Website des Unternehmens aus den Signaturwerten.'];
        }
        $result = [];
        foreach ($items as $item) {
            $result[] = $item;
            if (!in_array($item['token'], ['{user.phone}', '{user.mobile}'], true)) continue;
            $token = substr($item['token'], 0, -1).'.cl}';
            if (in_array($token, $tokens, true)) continue;
            $item['token'] = $token;
            $item['label'] .= ' – leere Zeile entfernen';
            $item['description'] = 'Bei leerem Wert entfällt die ganze Textzeile einschließlich Beschriftung; in Tabellen nur innerhalb derselben Zelle.';
            $result[] = $item;
        }
        return $result;
    }

    private static function baseItems(string $context): array
    {
        if ($context === 'mail-signature') {
            return [...self::items('offer-mail'), [
                'token'=>'{company.logo_url:100}', 'label'=>'Firmenlogo (Breite in px)',
                'group'=>'Mandant – Angebots-Mail',
                'description'=>'Logo als Bild mit 100 px Breite und proportionaler Höhe. Breite von 1 bis 2000 px; ohne Unternehmenslogo wird das Mail-Logo des Nachrichtenmandanten verwendet.',
            ]];
        }
        if ($context === 'tender-package') {
            return self::withCompany([self::item('tender.title'), self::item('company.name', 'Name', 'Mandant'), self::item('download.expires_at')]);
        }
        if ($context === 'cooperation') {
            $items = self::items('offer-text');
            $used = array_column($items, 'token');
            foreach (explode(' ', self::KEYS['cooperation']) as $key) {
                if (!in_array('{'.$key.'}', $used, true)) $items[] = self::item($key);
            }
            return $items;
        }
        if ($context === 'tender-approval') {
            return self::withCompany([
                self::item('tender.title'), self::item('tender.deadline', 'Abgabefrist'), self::item('customer.name'),
                self::item('approval.url', 'Link zur Freigabe (Button)'), self::item('approval.rule', 'Freigaberegel'),
                self::item('approval.recipient.name', 'Prüfer: Name'), self::item('approval.recipient.email', 'Prüfer: E-Mail-Adresse'),
                self::item('approval.requester.name', 'Name'), self::item('approval.requester.email', 'E-Mail-Adresse'),
            ]);
        }
        if ($context === 'tender-submission') {
            return array_values(array_filter(self::items('tender-documents'), static fn(array $item): bool => !in_array($item['token'], ['{tender.status}', '{tender.admin_url}'], true)));
        }
        $keys = self::KEYS[$context] ?? '';
        $extra = match ($context) {
            'offer-sales' => 'sales.name sales.email mail.to mail.subject',
            'customer-reminder' => 'offer.sent_at offer.reminder_days',
            'sales-reminder' => 'sales.name sales.email offer.sent_at offer.reminder_days',
            'approval-request' => 'approval.url approval.note approval.responsible.name approval.responsible.email',
            'approval-granted' => 'approval.url approval.note approval.approved_by.name approval.approved_by.email approval.requester.name approval.requester.email sales.name sales.email',
            default => '',
        };
        if ($extra !== '') $keys = self::KEYS['offer-mail'].' '.$extra;
        $catalog = [];
        foreach (OfferTextVariableService::systemVariableCatalog() as $row) $catalog[$row['display']] = $row;
        $items = [];
        if (in_array($context, ['signature', 'newsletter-signature'], true)) {
            foreach (SignatureFieldService::definitions() as $key => $definition) {
                $items[] = self::item(SignatureFieldService::variableKey($key), $definition['label'], 'Signatur');
            }
            if ($context === 'newsletter-signature') {
                $items[] = self::item('signatur', 'Vollständige persönliche Signatur', 'Signatur');
                $items[] = self::item('logo:70', 'Logo (70 Pixel hoch)', 'Signatur');
            }
            return $items;
        }
        if ($context === 'offer-text') {
            foreach ($catalog as $row) {
                if ($row['category'] === 'Mandant – Angebots-Mail') continue;
                $items[] = ['token'=>$row['display'], 'label'=>$row['label'], 'group'=>$row['category'], 'description'=>$row['description']];
            }
            $used = array_column($items, 'token');
            foreach (self::customItems() as $item) {
                if (!in_array($item['token'], $used, true)) $items[] = $item;
            }
            return $items;
        }
        foreach (array_filter(explode(' ', $keys)) as $key) {
            $row = $catalog['{'.$key.'}'] ?? null;
            $items[] = $row ? ['token'=>'{'.$key.'}', 'label'=>$row['label'], 'group'=>$row['category'], 'description'=>$row['description']] : self::item($key);
        }
        if (in_array($context, ['offer-mail','offer-sales','customer-reminder','sales-reminder','approval-request','approval-granted','lead','invitation','price-request','tender-documents','public-request'], true)) {
            $items = self::withCompany($items);
        }
        if (in_array($context, ['offer-mail','offer-sales','customer-reminder','sales-reminder','approval-request','approval-granted','lead','invitation','price-request','tender-documents','public-request','newsletter','introduction','tender-request'], true)) {
            $items = array_merge($items, MailAuthenticityVariableService::catalog());
        }
        return $items;
    }

    private static function withCompany(array $items): array
    {
        $used=array_column($items,'token');
        foreach(MailCompanyVariableService::catalog() as $item) {
            if(!in_array($item['token'],$used,true)) $items[]=$item;
        }
        // {mandant.name} überall dort anbieten, wo Unternehmensvariablen aufgelöst werden (25.11.2026).
        if(!in_array('{mandant.name}',$used,true)) $items[]=self::tenantNameItem();
        return $items;
    }

    private static function tenantNameItem(): array
    {
        foreach (OfferTextVariableService::systemVariableCatalog() as $row) {
            if ($row['key'] === 'mandant.name') return ['token'=>$row['display'], 'label'=>$row['label'], 'group'=>$row['category'], 'description'=>$row['description']];
        }
        return self::item('mandant.name', 'Mandantenname', 'Mandant');
    }

    private static function customItems(): array
    {
        try {
            $pdo = \App\Core\Database::optionalPdo();
            if (!$pdo || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'global_text_variables')) return [];
            $items = [];
            foreach ($pdo->query('SELECT variable_key,label,description FROM global_text_variables WHERE is_active=1 ORDER BY sort_order,variable_key')->fetchAll() as $row) {
                $key = preg_replace('/^wenzel(?=[._])/', 'mandant', trim((string)$row['variable_key']));
                if (!preg_match('/^[a-zA-Z0-9_.:-]+$/', $key)) continue;
                $item = self::item($key, trim((string)$row['label']) ?: $key, 'Eigene Variablen');
                $item['description'] = trim((string)$row['description']) ?: $item['description'];
                $items[] = $item;
            }
            return $items;
        } catch (\Throwable $exception) {
            error_log('Editor variable catalog unavailable: '.$exception->getMessage());
            return [];
        }
    }

    private static function item(string $key, string $label = '', string $group = ''): array
    {
        $groups = ['cooperation'=>'Kooperationsvereinbarung','customer'=>'Kunde','contact'=>'Ansprechpartner','offer'=>'Angebot','lead'=>'Lead','user'=>'Benutzer','responsible'=>'Verantwortliche','sales'=>'Kundenbetreuer','company'=>'Unternehmen','invite'=>'Einladung','system'=>'System','price_request'=>'Preisanfrage','request'=>'Anfrage','tender'=>'Ausschreibung','download'=>'Download','documents'=>'Dokumente','document'=>'Dokument','approval'=>'Freigabe','mail'=>'Mail','created_by'=>'Ersteller'];
        $labels = ['id'=>'ID','name'=>'Name','number'=>'Nummer','title'=>'Titel','subject'=>'Betreff','type'=>'Art','status'=>'Status','url'=>'Link','admin_url'=>'Interner Link','portal_url'=>'Kundenlink','comment'=>'Kommentar','change'=>'Änderung','email'=>'E-Mail-Adresse','phone'=>'Telefon','signature'=>'Signatur','signatur'=>'Signatur','username'=>'Benutzername','first_name'=>'Vorname','last_name'=>'Nachname','position'=>'Position','department'=>'Abteilung','salutation'=>'Anrede','salutation_formal'=>'Formelle Anrede','salutation_formal_comma'=>'Formelle Anrede mit Komma','salutation_short'=>'Kurzanrede','briefanrede'=>'Briefanrede','letter_salutation'=>'Briefanrede','lastname'=>'Nachname','contact_name'=>'Ansprechpartner','contact'=>'Ansprechpartner','ansprechpartner'=>'Ansprechpartner','expires_days'=>'Gültigkeitsdauer in Tagen','link'=>'Link','city'=>'Ort','street'=>'Straße','zip'=>'Postleitzahl','street_addition'=>'Adresszusatz','name_addition'=>'Namenszusatz','token'=>'Referenz','kind'=>'Art','service'=>'Leistung','summary'=>'Zusammenfassung','route'=>'Strecke','reject_url'=>'Ablehnungslink','label'=>'Bezeichnung','deadline'=>'Frist','expires_at'=>'Gültig bis','count'=>'Anzahl','list'=>'Liste','date'=>'Datum','place'=>'Ort','page_break'=>'Seitenumbruch','break'=>'Seitenumbruch','project'=>'Projekt','sender_name'=>'Absendername','sender_address'=>'Absenderadresse','sent_at'=>'Versanddatum','reminder_days'=>'Erinnerungsfrist in Tagen','note'=>'Anmerkung','to'=>'Empfänger','vorname'=>'Vorname','nachname'=>'Nachname','firma'=>'Firma','land'=>'Land','sprache'=>'Sprache','abteilung'=>'Abteilung','jahr'=>'Aktuelles Jahr','absender'=>'Absendername','absender_email'=>'Absender-E-Mail','absender_telefon'=>'Absendertelefon','absender_signatur'=>'Absendersignatur','ausschreibung'=>'Ausschreibung','kunde'=>'Kunde','frist'=>'Antwortfrist','offer_number'=>'Angebotsnummer','customer_name'=>'Firmenname','offer_title'=>'Angebotstitel','customer_salutation_formal'=>'Formelle Anrede','customer_salutation_formal_comma'=>'Formelle Anrede mit Komma','customer_briefanrede'=>'Briefanrede','company'=>'Firmenname','processor'=>'Innendienst-Signatur','sales'=>'Kundenbetreuer-Signatur','innendienst'=>'Innendienst-Signatur','aussendienst'=>'Kundenbetreuer-Signatur'];
        $parts = explode('.', $key);
        $last = end($parts);
        $label = $label ?: ($labels[$last] ?? $key);
        if (count($parts) > 2) $label = match ($parts[1]) {'responsible'=>'Verantwortliche: ', 'approved_by'=>'Freigegeben von: ', 'requester'=>'Angefordert von: ', default=>''}.$label;
        if (str_starts_with($key, 'mandant_') || str_starts_with($key, 'mandant.')) {
            $group = 'Mandant';
            if (str_contains($key, 'signatur') || str_contains($key, 'signature')) $label = str_contains($key, 'aussendienst') || str_contains($key, 'sales') ? 'Signatur Kundenbetreuer' : 'Signatur Innendienst';
            elseif (preg_match('/^mandant_(innendienst|aussendienst)_(.+)$/', $key, $match)) $label = ($match[1] === 'innendienst' ? 'Innendienst – ' : 'Kundenbetreuer – ').(['name'=>'Name','funktion'=>'Funktion','email'=>'E-Mail','telefon'=>'Telefon'][$match[2]] ?? $match[2]);
        }
        $group = $group ?: ($groups[$parts[0]] ?? 'Allgemein');
        return ['token'=>'{'.$key.'}', 'label'=>$label, 'group'=>$group, 'description'=>$group.' – '.$label];
    }
}
