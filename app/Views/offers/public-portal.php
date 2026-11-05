<?php declare(strict_types=1);
    // Decision V4 (05.11.2026): the same portal for a customer link of any tenant ($portalLink); the existing
    // token links of Wenzel keep their URLs and texts unchanged.
    $portalLinkId = isset($portalLink) ? (int)$portalLink : 0;
    $portalQuery = $portalLinkId > 0 ? 'link='.$portalLinkId : 'token='.rawurlencode((string)$token);
    $portalCompanyLabel = (string)($portalCompany ?? 'Wenzel Logistics');
    \App\Views\OfferPortalRenderer::head('Angebot '.$offer['offer_number'], $portalStyle, $portalNoindexNofollow);
    echo '<div class="w-public-hero"><div class="w-public-hero-main"><div class="w-public-hero-content"><div class="w-page-kicker">'.e($portalCompanyLabel.' Kundenbereich').'</div><h1>Angebot '.e((string)$offer['offer_number']).'</h1><div class="w-muted">'.e((string)$offer['customer_name']).' · '.e((string)($offer['title'] ?: $offer['project_name'] ?: 'Angebot')).'</div><div class="w-public-status"><span>Angebotsdatum: <strong>'.e($fmtDate($offer['offer_date'] ?? '')).'</strong></span><span>Gültig bis: <strong>'.e($fmtDate($offer['valid_until'] ?? '')).'</strong></span><span class="w-public-status-badge '.e($portalStatusClass).'">Status: <strong>'.e($portalStatusLabel).'</strong></span></div><div class="uk-margin-small-top"><a class="uk-button w-primary" href="/angebot/download?'.e($portalQuery).'"><span uk-icon="download"></span> Angebot herunterladen</a></div></div><div class="w-public-logo-wrap">'.(($portalLogoUrl ?? '/asset/portal-logo') !== '' ? '<img class="w-public-logo" src="'.e((string)($portalLogoUrl ?? '/asset/portal-logo')).'" alt="'.e($portalCompanyLabel).'">' : '').'</div></div></div>';
    if ($done !== '') { echo '<div class="uk-alert-success" uk-alert><strong>Danke.</strong> Ihre Rückmeldung wurde gespeichert und die zuständigen Ansprechpartner wurden informiert.</div>'; }
    if ($error === 'reason') { echo '<div class="uk-alert-warning" uk-alert>Bitte geben Sie für Ablehnung oder Änderungswunsch einen Grund bzw. eine Nachricht ein.</div>'; }
    elseif ($error !== '') { echo '<div class="uk-alert-danger" uk-alert>Die Rückmeldung konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.</div>'; }

    echo '<div class="w-public-grid"><div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><h2 class="w-card-title">Ihr Angebotsdownload</h2><p class="w-muted">Hier können Sie das für Sie bereitgestellte Angebots-PDF herunterladen. Dieser Direktlink gilt nur für dieses konkrete Angebot und benötigt keinen Login.</p><a class="uk-button w-primary" href="/angebot/download?'.e($portalQuery).'"><span uk-icon="file-pdf"></span> PDF herunterladen</a></div>';
    if ($offerAccepted) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card w-public-action-card"><h2 class="w-card-title">Angebot angenommen</h2><div class="uk-alert-success" uk-alert><strong>Status:</strong> Dieses Angebot wurde angenommen.<br><strong>Angenommen am:</strong> '.e($fmtDateTime($acceptedAt)).'</div><p class="w-muted">Weitere Aktionen sind für dieses Angebot nicht mehr erforderlich. Innendienst bzw. Angebotsverfasser, Kundenbetreuer und gegebenenfalls hinterlegte Disponenten wurden informiert.</p></div>';
    } else {
        echo '<div class="uk-card uk-card-default uk-card-body w-card w-public-action-card"><h2 class="w-card-title">Rückmeldung zum Angebot</h2><p class="w-muted">Sie können das Angebot annehmen, ablehnen oder Änderungen anfordern. Bei Annahme werden Innendienst bzw. Angebotsverfasser, Kundenbetreuer und gegebenenfalls hinterlegte Disponenten automatisch per E-Mail informiert.</p><form method="post">'.csrf_field().''.($portalLinkId > 0 ? '<input type="hidden" name="link" value="'.$portalLinkId.'">' : '<input type="hidden" name="token" value="'.e($token).'">').'<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Ihr Name</label><input class="uk-input" name="customer_name" value="'.e($customerContactName).'"></div><div class="uk-width-1-2@m"><label>Ihre E-Mail</label><input class="uk-input" type="email" name="customer_email" value="'.e($defaultCustomerEmail).'"></div><div class="uk-width-1-1"><label>Grund / Nachricht bei Ablehnung oder Änderungswunsch</label><textarea class="uk-textarea" name="reason" placeholder="Ihre Nachricht an '.e($portalCompanyLabel).'"></textarea></div></div><div class="w-public-btn-row uk-margin-top"><button class="uk-button w-public-action-btn w-public-action-accept" name="customer_action" value="accepted"><span uk-icon="check"></span> Angebot annehmen</button><button class="uk-button w-public-action-btn w-public-action-change" name="customer_action" value="change_requested"><span uk-icon="pencil"></span> Änderungen anfordern</button><button class="uk-button w-public-action-btn w-public-action-reject" name="customer_action" value="rejected"><span uk-icon="close"></span> Angebot ablehnen</button></div></form></div>';
    }
    echo '</div><div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-public-contact uk-margin-bottom"><h3>Ihr Kundenkontakt</h3><strong>'.e($customerContactName ?: (string)$offer['customer_name']).'</strong><div class="w-small w-muted">'.e((string)(($offer['contact_position'] ?? '') ?: ($offer['contact_department'] ?? ''))).'</div><div class="w-small">'.e($defaultCustomerEmail ?: '—').'</div><div class="w-small">'.e((string)(($offer['contact_mobile'] ?? '') ?: ($offer['contact_phone'] ?? $offer['customer_phone'] ?? '—'))).'</div></div>';
    $portalContacts = [];
    foreach ([$processorContact, $salesContact] as $c) {
        if (!$c) { continue; }
        $cid = (int)($c['id'] ?? 0);
        if ($cid > 0 && isset($portalContacts[$cid])) { continue; }
        $portalContacts[$cid ?: count($portalContacts)] = $c;
    }
    $renderPortalInternalContact = static function(array $c) use ($portalQuery): string {
        $name = (string)($c['name'] ?? '');
        $title = (string)(($c['role_title'] ?? '') ?: ($c['department_name'] ?? ''));
        $email = (string)(($c['email'] ?? '') ?: '—');
        $phone = (string)((($c['phone'] ?? '') ?: ($c['mobile'] ?? '')) ?: '—');
        $photoPath = trim((string)($c['photo_path'] ?? ''));
        $initial = mb_strtoupper(mb_substr(trim($name) !== '' ? trim($name) : 'A', 0, 1, 'UTF-8'), 'UTF-8');
        $html = '<div class="w-public-contact-person">';
        if ($photoPath !== '' && (int)($c['id'] ?? 0) > 0) {
            $html .= '<img class="w-public-contact-photo" src="/angebot/contact-photo?'.e($portalQuery).'&amp;id='.(int)$c['id'].'" alt="Foto '.e($name).'" loading="lazy">';
        } else {
            $html .= '<div class="w-public-contact-placeholder" aria-hidden="true">'.e($initial).'</div>';
        }
        $html .= '<div class="w-public-contact-body"><strong>'.e($name).'</strong><div class="w-small w-muted">'.e($title).'</div><div class="w-small">'.e($email).'</div><div class="w-small">'.e($phone).'</div></div></div>';
        return $html;
    };
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-public-contact uk-margin-bottom"><h3>Ansprechpartner</h3>';
    if ($portalContacts) {
        echo '<div class="w-public-contact-list">';
        foreach ($portalContacts as $c) { echo $renderPortalInternalContact($c); }
        echo '</div>';
    } else {
        echo '<div class="w-muted">Noch nicht hinterlegt.</div>';
    }
    echo '</div>';
    echo '</div></div>';
    \App\Views\OfferPortalRenderer::foot($portalFooter);
