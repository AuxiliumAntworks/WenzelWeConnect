<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Read model for the existing offer document overview; no files, writes or transports. */
final class TenantOfferDocumentPage
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(array $context, int $offerId, string $secret): array
    {
        $actor=(int)($context['actor']??0);$tenant=(int)($context['tenant']??0);
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled() || min($actor,$tenant,$offerId)<1) {
            throw new DomainException('Angebotsdokumente sind nicht freigegeben.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentübersicht benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $sources=(new TenantOfferDocumentSources($this->pdo))->inSnapshot($actor,$tenant,$offerId);
            $customer=(int)$sources['documentOffer']['customer_id'];
            $panel=(new TenantCustomerDocumentPanels($this->pdo))->inSnapshot($context,$customer,$offerId,$secret);
            $relatedDocuments=[];
            foreach ($panel['rows'] as $row) {$row['_document_source']='customer_document';$relatedDocuments[]=$row;}
            foreach ($sources['relatedLeadDocuments'] as $row) {$row['_document_source']='lead_document';$relatedDocuments[]=$row;}
            usort($relatedDocuments,static function(array $left,array $right): int {
                $date=strcmp((string)($right['created_at']??''),(string)($left['created_at']??''));
                return $date!==0?$date:((int)($right['id']??0)<=>(int)($left['id']??0));
            });
            $access=new TenantOfferAccess($this->pdo);$actions=[];
            foreach (['source_mail.attach','documents.download','documents.remove','archives.download','edit'] as $action) {
                $actions[$action]=false;
                try {$access->offer($actor,$tenant,$offerId,$action);$actions[$action]=true;}catch(DomainException) {}
            }
            $addressMapsReady=DatabaseSchema::tableExists($this->pdo,'customer_address_maps')
                && DatabaseSchema::tableExists($this->pdo,'offer_address_maps');
            $customerAddressMaps=[];$offerAddressMaps=[];
            if ($addressMapsReady) {
                // Match the deployed document panel: only maps of this tenant AND current customer.
                // The overview uses metadata only; do not load/decode rows_json or read map images.
                $q=$this->pdo->prepare('SELECT id,customer_id,title,created_at FROM customer_address_maps
                    WHERE customer_id=? AND tenant_id=? ORDER BY created_at DESC,id DESC');
                $q->execute([$customer,$tenant]);$customerAddressMaps=$q->fetchAll(PDO::FETCH_ASSOC);
                $q=$this->pdo->prepare('SELECT m.id,m.customer_id,m.title,m.created_at FROM offer_address_maps a
                    JOIN customer_address_maps m ON m.id=a.map_id
                    WHERE a.offer_id=? AND m.tenant_id=? AND m.customer_id=? ORDER BY a.created_at,m.id');
                $q->execute([$offerId,$tenant,$customer]);$offerAddressMaps=$q->fetchAll(PDO::FETCH_ASSOC);
            }
            $this->pdo->commit();
            return $sources+[
                'documentContext'=>$context,'documentPanel'=>$panel,'relatedCustomerDocumentsReady'=>true,
                'relatedCustomerDocuments'=>$panel['rows'],'relatedDocuments'=>$relatedDocuments,
                'canUploadOfferDocuments'=>$panel['upload'],'documentUploadForm'=>$panel['form'],
                'documentActions'=>$actions,'addressMapsReady'=>$addressMapsReady,
                'customerAddressMaps'=>$customerAddressMaps,'offerAddressMaps'=>$offerAddressMaps,
            ];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
