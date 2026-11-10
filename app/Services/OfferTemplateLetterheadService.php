<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\{PermissionConflict,TenantAccess,TenantOfferResources};
use DomainException;
use InvalidArgumentException;
use PDO;
use setasign\Fpdi\PdfParser\StreamReader;

/** Persisted letterhead override per tenant and PDF template. Historical PDF bytes stay untouched. */
final class OfferTemplateLetterheadService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'offer_template_letterheads')
            && DatabaseSchema::hasColumn($this->pdo, 'offer_templates', 'pdf_layout_key');
    }

    public function authorize(int $actor, int $tenant, bool $lock = false): bool
    {
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $this->pdo->prepare('SELECT access_enabled FROM app_tenants WHERE id=?'.$suffix);
        $q->execute([$tenant]);
        $enabled = $q->fetchColumn();
        if ($enabled === false) throw new DomainException('Mandant nicht verfügbar.');
        // Decision T8: an active global sysadmin also maintains a tenant still in setup (access not yet enabled).
        if (SysadminAccess::allows($this->pdo, $actor, $lock)) return true;
        if (!(int)$enabled) throw new DomainException('Mandant nicht verfügbar.');
        $q = $this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
            JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active'
            WHERE u.id=? AND u.status='active' AND (p.code='offers.templates' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
        $q->execute([$tenant,$actor]);
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung zur PDF-Vorlagenpflege in diesem Mandanten.');
        return false;
    }

    public function annual(int $actor, int $tenant): array
    {
        $global = $this->authorize($actor,$tenant);
        // Decision T2: the annual template of the tenant (own copy preferred, otherwise the granted one); the legacy owner
        // keeps its previous rule.
        $row = \App\Tenancy\TenantPdfTemplates::forKey($this->pdo, $tenant === \App\Tenancy\TenantLegacyOwner::id($this->pdo) ? null : $tenant, 'annual', 't.name,t.is_active');
        if ($row && empty($row['is_active'])) $row = null;
        if (!$row) throw new DomainException('Die PDF-Vorlage Jahresofferte ist nicht verfügbar.');
        if (!$global) (new TenantOfferResources($this->pdo))->require($tenant,'template',(int)$row['id']);
        return $row;
    }

    public function metadata(int $tenant, int $template): array
    {
        $q = $this->pdo->prepare('SELECT first_filename,following_filename,sha256,revision,OCTET_LENGTH(pdf_bytes) size,updated_at FROM offer_template_letterheads WHERE tenant_id=? AND template_id=?');
        $q->execute([$tenant,$template]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: ['first_filename'=>null,'following_filename'=>null,'sha256'=>null,'revision'=>0,'size'=>0,'updated_at'=>null];
    }

    /** Only genuine HTTP uploads enter the public controller. */
    public static function uploaded(array $upload): array
    {
        if (($upload['error']??null)!==UPLOAD_ERR_OK || !is_string($upload['tmp_name']??null) || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('Bitte eine PDF-Datei bis 5 MiB hochladen.');
        }
        $size = filesize($upload['tmp_name']);
        if ($size===false || $size<5 || $size>self::MAX_BYTES) throw new InvalidArgumentException('Das Briefpapier darf höchstens 5 MiB groß sein.');
        $bytes = file_get_contents($upload['tmp_name'], false, null, 0, self::MAX_BYTES+1);
        if (!is_string($bytes)) throw new InvalidArgumentException('Briefpapier konnte nicht gelesen werden.');
        return ['bytes'=>$bytes,'filename'=>is_string($upload['name']??null)?$upload['name']:'Briefpapier.pdf'];
    }

    public static function validate(string $bytes): void
    {
        if (strlen($bytes)<5 || strlen($bytes)>self::MAX_BYTES * 3 || !str_starts_with($bytes,'%PDF-') || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!=='application/pdf') {
            throw new InvalidArgumentException('Bitte ein gültiges PDF-Briefpapier bis 5 MiB auswählen.');
        }
        // Each separately maintained file represents exactly one background page.
        try {
            $pdf = new \Mpdf\Mpdf();
            $count = $pdf->setSourceFile(StreamReader::createByString($bytes));
            if ($count!==1) throw new InvalidArgumentException('Bitte für erste Seite und Folgeseiten jeweils eine einseitige PDF-Datei verwenden.');
            for ($page=1;$page<=$count;$page++) $pdf->importPage($page);
        } catch (InvalidArgumentException $error) { throw $error;
        } catch (\Throwable $error) {
            throw new InvalidArgumentException('Das PDF-Briefpapier ist nicht importierbar. Bitte ein unverschlüsseltes PDF verwenden.',0,$error);
        }
    }

    public function save(int $actor, int $tenant, int $template, int $revision, ?array $upload): void
    {
        // Validate potentially expensive PDF parsing before acquiring database locks.
        if ($upload!==null) {
            if (!$upload || array_diff(array_keys($upload),['first','following'])) throw new InvalidArgumentException('Bitte ein Briefpapier auswählen.');
            foreach ($upload as $file) self::validate($file['bytes']);
        }
        if ($this->pdo->inTransaction()) throw new \LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $global = $this->authorize($actor,$tenant,true);
            $q = $this->pdo->prepare("SELECT id FROM offer_templates WHERE id=? AND pdf_layout_key='annual' AND is_active=1 FOR UPDATE");
            $q->execute([$template]);
            if (!$q->fetchColumn()) throw new DomainException('Nur die Jahresofferte kann hier geändert werden.');
            if (!$global) {
                // Lock ownership/grants so revocation cannot race this write.
                $q=$this->pdo->prepare("SELECT resource_id FROM tenant_offer_resources WHERE resource_kind='template' AND resource_id=? FOR UPDATE");$q->execute([$template]);$q->fetchAll();
                $q=$this->pdo->prepare("SELECT tenant_id FROM tenant_offer_resource_grants WHERE resource_kind='template' AND resource_id=? FOR UPDATE");$q->execute([$template]);$q->fetchAll();
                (new TenantOfferResources($this->pdo))->require($tenant,'template',$template);
            }
            $before = $this->metadata($tenant,$template);
            if ((int)$before['revision']!==$revision) throw new PermissionConflict('Das Briefpapier wurde inzwischen geändert. Bitte neu laden.');
            $first=$following=$firstName=$followingName=$bytes=null;
            if ($upload!==null) {
                $q=$this->pdo->prepare('SELECT first_pdf_bytes,following_pdf_bytes,first_filename,following_filename FROM offer_template_letterheads WHERE tenant_id=? AND template_id=?');
                $q->execute([$tenant,$template]);$stored=$q->fetch(PDO::FETCH_ASSOC)?:[];
                $first=$upload['first']['bytes']??$stored['first_pdf_bytes']??null;
                $following=$upload['following']['bytes']??$stored['following_pdf_bytes']??null;
                $firstName=isset($upload['first'])?self::filename($upload['first']['filename']):($stored['first_filename']??null);
                $followingName=isset($upload['following'])?self::filename($upload['following']['filename']):($stored['following_filename']??null);
                if ($first===null || $following===null) throw new InvalidArgumentException('Bitte bei der ersten Einrichtung beide PDF-Dateien hochladen: erste Seite und Folgeseiten.');
                $bytes=self::combine($first,$following);
            }
            $hash=$bytes===null?null:hash('sha256',$bytes);
            $q=$this->pdo->prepare('INSERT INTO offer_template_letterheads(tenant_id,template_id,pdf_bytes,first_filename,following_filename,sha256,revision,updated_by) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE pdf_bytes=VALUES(pdf_bytes),first_filename=VALUES(first_filename),following_filename=VALUES(following_filename),sha256=VALUES(sha256),revision=VALUES(revision),updated_by=VALUES(updated_by),updated_at=NOW()');
            $q->execute([$tenant,$template,$bytes,$firstName,$followingName,$hash,$revision+1,$actor]);
            // Separate bounded packets; all three blobs and the audit commit atomically.
            $this->pdo->prepare('UPDATE offer_template_letterheads SET first_pdf_bytes=? WHERE tenant_id=? AND template_id=?')->execute([$first,$tenant,$template]);
            $this->pdo->prepare('UPDATE offer_template_letterheads SET following_pdf_bytes=? WHERE tenant_id=? AND template_id=?')->execute([$following,$tenant,$template]);
            $data=json_encode(['tenant_id'=>$tenant,'template_id'=>$template,'before_sha256'=>$before['sha256'],'after_sha256'=>$hash,'revision'=>$revision+1,'sysadmin'=>$global],JSON_THROW_ON_ERROR);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
                ->execute([$actor,'settings.pdf_letterhead.changed','offer_templates',(string)$template,$data]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private static function filename(string $name): string
    {
        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',basename(str_replace('\\','/',$name)))?:'Briefpapier.pdf',0,255);
    }

    private static function combine(string $first, string $following): string
    {
        $pdf=new \Mpdf\Mpdf(['margin_top'=>0,'margin_bottom'=>0,'margin_left'=>0,'margin_right'=>0]);
        foreach ([$first,$following] as $index=>$bytes) {
            $pdf->setSourceFile(StreamReader::createByString($bytes));
            $id=$pdf->importPage(1);$size=$pdf->getTemplateSize($id);
            $pdf->AddPageByArray(['orientation'=>$size['orientation'],'newformat'=>[$size['width'],$size['height']]]);
            $pdf->useTemplate($id,0,0,$size['width'],$size['height']);
        }
        $combined=$pdf->Output('','S');
        if (strlen($combined)>self::MAX_BYTES*3) throw new InvalidArgumentException('Die Briefpapierdateien sind nach dem Import zu groß.');
        return $combined;
    }

    public function download(int $actor, int $tenant, string $kind): string
    {
        if (!in_array($kind,['first','following'],true)) throw new InvalidArgumentException('Ungültige Briefpapierseite.');
        $template=$this->annual($actor,$tenant);
        $q=$this->pdo->prepare('SELECT '.$kind.'_pdf_bytes FROM offer_template_letterheads WHERE tenant_id=? AND template_id=?');
        $q->execute([$tenant,$template['id']]);$bytes=$q->fetchColumn();
        if (!is_string($bytes)) throw new DomainException('Kein eigenes Briefpapier hinterlegt.');
        return $bytes;
    }

    /** Caller supplies an already authorized offer; NULL means retain the existing company background. */
    public function capture(array $offer, ?int $tenant = null): ?array
    {
        $template=(int)($offer['template_id']??0);
        if ($template<1 || !$this->ready()) return null;
        if ($tenant !== null && isset($offer['tenant_id']) && (int)$offer['tenant_id'] !== $tenant) throw new DomainException('Fremder Briefpapierbezug.');
        $tenant ??= (new \App\Tenancy\TenantCompanyContacts($this->pdo))->tenantForOffer($offer);
        if ($tenant<1) throw new DomainException('Mandantenbezug für das Briefpapier fehlt.');
        $q=$this->pdo->prepare("SELECT h.pdf_bytes,h.sha256 FROM offer_template_letterheads h JOIN offer_templates t ON t.id=h.template_id WHERE h.tenant_id=? AND h.template_id=? AND t.pdf_layout_key='annual'");
        $q->execute([$tenant,$template]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['pdf_bytes']===null) return null;
        $bytes=(string)$row['pdf_bytes'];
        if (strlen($bytes)>self::MAX_BYTES * 3 || !str_starts_with($bytes,'%PDF-') || !hash_equals((string)$row['sha256'],hash('sha256',$bytes))) throw new DomainException('Gespeichertes Briefpapier ist beschädigt.');
        return ['mime_type'=>'application/pdf','size'=>strlen($bytes),'sha256'=>$row['sha256'],'content_base64'=>base64_encode($bytes),'template_id'=>$template,'tenant_id'=>$tenant];
    }

    /** Native PDF contents retain their positions; mPDF supplies only the configured background. */
    public function applyToNative(string $binary, array $offer): string
    {
        $asset=$this->capture($offer);
        if ($asset===null) return $binary;
        $pdf=new \Mpdf\Mpdf();
        $pdf->SetDocTemplate(StreamReader::createByString(base64_decode($asset['content_base64'],true)),true);
        $pages=$pdf->setSourceFile(StreamReader::createByString($binary));
        for ($page=1;$page<=$pages;$page++) {
            if ($page>1) $pdf->AddPage();
            $pdf->useTemplate($pdf->importPage($page),0,0,210,297);
        }
        return $pdf->Output('','S');
    }
}
