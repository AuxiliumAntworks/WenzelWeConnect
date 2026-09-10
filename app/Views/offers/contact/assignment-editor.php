<?php
    $html = '<input type="hidden" name="wenzel_contacts_present" value="1">';
    $html .= '<style>.w-contact-role-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px}.w-contact-role-card{border:1px solid #e3e7ee;border-radius:10px;background:#fff;padding:14px;min-width:0}.w-contact-role-card--automatic{background:#f7fbef;border-color:#cfe5aa}.w-contact-role-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:10px}.w-contact-role-title{font-weight:800;color:#111429}.w-contact-role-badge{display:inline-flex;align-items:center;border-radius:999px;background:#e7f4d2;color:#3f6212;font-size:.72rem;font-weight:800;padding:4px 8px}.w-contact-choice-list{display:grid;gap:8px}.w-contact-choice{display:flex;gap:9px;align-items:flex-start;border:1px solid #edf0f4;border-radius:8px;padding:9px 10px;background:#fafbfc;cursor:pointer}.w-contact-choice input{margin-top:3px}.w-contact-choice strong{display:block;font-size:.93rem;line-height:1.2}.w-contact-choice span{display:block;font-size:.78rem;color:#6b7280;line-height:1.25;margin-top:2px}.w-contact-role-empty{font-size:.85rem;color:#6b7280;background:#f8fafc;border-radius:8px;padding:10px}@media(max-width:640px){.w-contact-role-grid{grid-template-columns:1fr}.w-contact-role-card{padding:12px}.w-contact-role-head{display:block}.w-contact-role-head label{display:block;margin-top:8px}}</style>';
    $html .= '<div class="w-contact-role-grid">';
    foreach ($roles as $roleKey => $roleConfig) {
        $roleSelected = array_map('intval', (array)($selected[$roleKey] ?? []));
        $html .= '<section class="w-contact-role-card"><div class="w-contact-role-head"><div><div class="w-contact-role-title">'.e((string)$roleConfig['label']).(!empty($roleConfig['required']) ? ' *' : '').'</div><div class="w-small w-muted">Auswahl für diesen Angebotsbaustein</div></div><label><input class="uk-checkbox" type="checkbox" name="wenzel_contacts_pdf['.e($roleKey).']"'.checked((bool)($pdf[$roleKey] ?? 1)).'> PDF</label></div>';
        $contacts = (array)($roleConfig['contacts'] ?? []);
        if (!$contacts) {
            $html .= '<div class="w-contact-role-empty">Keine aktiven Kontakte für diese Rolle gepflegt.</div>';
        } else {
            $html .= '<div class="w-contact-choice-list">';
            foreach (\App\Services\PersonNameService::forList($contacts) as $contact) {
                $cid = (int)($contact['id'] ?? 0);
                if ($cid <= 0) { continue; }
                $meta = array_values(array_filter([
                    trim((string)($contact['area_name'] ?? '')),
                    trim((string)($contact['contact_role_name'] ?? '')),
                    trim((string)($contact['function_title'] ?? ($contact['role_title'] ?? ''))),
                    trim((string)($contact['email'] ?? '')),
                ], static fn(string $v): bool => $v !== ''));
                $html .= '<label class="w-contact-choice"><input class="uk-checkbox" type="checkbox" name="wenzel_contacts['.e($roleKey).'][]" value="'.$cid.'"'.(in_array($cid, $roleSelected, true) ? ' checked' : '').($roleKey==='sales'&&!$canManageSales?' disabled':'').'><span><strong>'.e((string)($contact['name'] ?? 'Kontakt')).'</strong><span>'.e(implode(' · ', $meta)).'</span></span></label>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }
    if (!$isPureDailyPriceOffer) {
        $html .= '<section class="w-contact-role-card w-contact-role-card--automatic"><div class="w-contact-role-head"><div><div class="w-contact-role-title">Bereichsleitung</div><div class="w-small w-muted">Aus den gewählten Disponenten abgeleitet</div></div><span class="w-contact-role-badge">Automatisch</span></div>';
        if (!$derivedAreaLeadContexts) {
            $html .= '<div class="w-contact-role-empty">Noch keine Bereichsleitung ermittelt. Wählen Sie mindestens einen Disponenten und speichern Sie das Angebot.</div>';
        } else {
            $html .= '<div class="w-contact-choice-list">';
            foreach ($derivedAreaLeadContexts as $context) {
                $areaNames = array_values(array_filter(array_map(static fn(array $area): string => trim((string)($area['name'] ?? '')), (array)($context['areas'] ?? []))));
                $meta = implode(', ', $areaNames);
                if (trim((string)($context['email'] ?? '')) !== '') { $meta .= ($meta !== '' ? ' · ' : '').trim((string)$context['email']); }
                $html .= '<div class="w-contact-choice" style="cursor:default"><span><strong>'.e((string)($context['name'] ?? 'Bereichsleitung')).'</strong><span>'.e($meta).'</span></span></div>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }
    $html .= '</div><div class="w-small w-muted uk-margin-small-top">'.($isPureDailyPriceOffer ? 'Reines Tagespreis-Angebot: Bei der erstmaligen Anlage wird der angemeldete Benutzer als Innendienst vorbelegt, sofern sein Kontakt tatsächlich als Innendienst gepflegt ist. Spätere manuelle Änderungen bleiben erhalten. Bereichsleitung wird nicht ermittelt und nicht im PDF angedruckt.' : 'Bereichsleiter werden ausschließlich aus den gewählten Disponenten ermittelt. Jeder Bereichsleiter wird im PDF nur einmal mit allen dafür benötigten Bereichen angedruckt. Die Vorschau wird nach dem Speichern aktualisiert.').'</div>';
    echo $html;
