<?php
declare(strict_types=1);
require __DIR__.'/support/offer_signature_bootstrap.php';

use App\Services\OfferSignatureService as Signature;
use App\Views\OfferSignatureRenderer as Renderer;

// A chosen sales contact wins even when hidden in the separate contact block.
orderingAssertSame(2,Signature::contactForRole(1,'sales',104)['id'],'Explicit hidden sales assignment lost precedence.');
// Inactive sales assignments fall back to the offer's processor, including when
// that processor is hidden in the separate contact block as well.
$contactPdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=2');
$contactPdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=0,show_on_offer=0 WHERE offer_id=1 AND assignment_role='processor'");
orderingAssertSame(1,Signature::contactForRole(1,'sales',104)['id'],'Inactive sales assignment prevented processor fallback.');
orderingAssertSame('Author signature',Renderer::plainForRole(1,'sales',false,104),'Sales fallback lost the processor signature text.');
$settings = (string)file_get_contents(__DIR__.'/../app/Views/settings/offer-numbering.php');
contactRoleAssert(str_contains($settings,'ohne Kundenbetreuer wird der Innendienst verwendet'),'Sales fallback is not documented in settings.');
echo "offer sales signature fallback test passed\n";
