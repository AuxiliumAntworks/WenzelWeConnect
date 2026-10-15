<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferSignatureService;
use DomainException;

/** Contact variables use the authorized, captured offer only; no workspace or live defaults. */
final class TenantOfferPdfContactVariables
{
    public function values(array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $processor = $this->contact($stand, ['processor']);
        $sales = $this->contact($stand, ['sales']) ?? $processor;
        $contact = $this->contact($stand, ['signature', 'processor', 'sales', 'contact'], true);
        $values = [];
        foreach (['innendienst'=>$processor, 'aussendienst'=>$sales] as $role=>$person) {
            $fields = ['name'=>'name', 'funktion'=>'role_title', 'abteilung'=>'department', 'email'=>'email', 'telefon'=>'phone'];
            if ($role === 'aussendienst') $fields += ['anrede'=>'salutation', 'nachname'=>'last_name', 'vorname'=>'first_name', 'mobil'=>'mobile'];
            foreach ($fields as $suffix=>$field) $values['mandant_'.$role.'_'.$suffix] = OfferSignatureService::contactValue($person, $field);
        }
        $values['mandant_innendienst_mobil'] = OfferSignatureService::contactMobileOrPhone($processor);
        foreach (['contact_name'=>'name', 'ansprechpartner'=>'name', 'contact_email'=>'email', 'contact_phone'=>'phone'] as $suffix=>$field) {
            $values['mandant_'.$suffix] = OfferSignatureService::contactValue($contact, $field);
        }
        foreach ($values as $key=>$value) $values['wenzel'.substr($key, 7)] = $value;
        $values['user.phone'] = (string)(($contact['phone'] ?? '') ?: ($contact['mobile'] ?? ''));
        $values['user.mobile'] = (string)($contact['mobile'] ?? '');
        return $values;
    }

    private function contact(array $stand, array $roles, bool $visibleOnly = false): ?array
    {
        $candidates = [];
        foreach ($stand['content']['offer_contact_assignments'] ?? [] as $assignment) {
            $priority = array_search($assignment['assignment_role'] ?? '', $roles, true);
            if ($priority === false) continue;
            if ((int)($assignment['offer_id'] ?? $stand['offer_id']) !== (int)$stand['offer_id']) throw new DomainException('Fremde Kontaktvariablen-Zuordnung.');
            if (isset($assignment['tenant_id']) && (int)$assignment['tenant_id'] !== (int)$stand['tenant_id']) throw new DomainException('Fremder Kontaktvariablen-Mandant.');
            if ($visibleOnly && (int)($assignment['show_on_pdf'] ?? $assignment['show_on_offer'] ?? 1) !== 1) continue;
            $id = (int)($assignment['contact_id'] ?? 0);
            $contact = $stand['parties']['internal_contacts'][$id] ?? null;
            if (!$contact || (int)($contact['id'] ?? 0) !== $id) throw new DomainException('Erfasster Kontaktvariablen-Stand fehlt.');
            if (isset($contact['tenant_id']) && (int)$contact['tenant_id'] !== (int)$stand['tenant_id']) throw new DomainException('Fremder Kontaktvariablen-Stand.');
            $candidates[] = ['priority'=>$priority, 'contact'=>$contact];
        }
        usort($candidates, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']
            ?: (int)($a['contact']['sort_order'] ?? 0) <=> (int)($b['contact']['sort_order'] ?? 0)
            ?: strcmp((string)($a['contact']['name'] ?? ''), (string)($b['contact']['name'] ?? ''))
            ?: (int)$a['contact']['id'] <=> (int)$b['contact']['id']);
        return $candidates[0]['contact'] ?? null;
    }
}
