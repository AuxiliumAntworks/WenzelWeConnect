<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Services\{FreightMatrixAiService,FreightMatrixAiDraft,FreightMatrixAiImage,FreightMatrixImportSelection,OfferFreightSaveService};
use App\Tenancy\LegacyOfferTenantGate;
use PDO;
use RuntimeException;
use Throwable;

/** Called only after the existing freight route's login, permission, status and CSRF checks. */
final class FreightMatrixAiImportController extends AbstractController
{
    public function __construct(?\App\Views\ViewRenderer $views=null, private readonly ?FreightMatrixAiService $ai=null, private readonly ?bool $layoutFlow=null) { parent::__construct($views); }
    private const FIELDS=['freight_type','freight_sender_country','freight_sender_zip','freight_sender_city','freight_load_unit_code','freight_weight_from','freight_weight_to','freight_length_cm','freight_width_cm','freight_height_cm','freight_stackable','matrix_import_price_basis','matrix_import_zone_kind','excel_matrix_data'];
    public function handle(PDO $pdo,int $offerId,int $blockInstanceId): string
    {
        header('Cache-Control: no-store');
        Auth::requirePermission('offers.edit');
        // Paket C-II-b (W2/W4): in the tenant offer path the block must belong to the tenant's offer; the imported set
        // becomes the tenant's own in OfferFreightSaveService.
        if (LegacyOfferTenantGate::active()) LegacyOfferTenantGate::block($offerId, $blockInstanceId);
        $error='';$result=null;$token='';$post=[];$imageBytes=null;$imageSelected=false;
        try{
            $action=$_POST['freight_ai_action']??'';
            if($action==='confirm'){
                $token=$_POST['freight_ai_token']??null;
                $draft=FreightMatrixAiDraft::get($token,$offerId,$blockInstanceId);
                $_POST=$draft['post']+['action'=>'import_offer_excel_matrix','offer_id'=>(string)$offerId,'block_instance_id'=>(string)$blockInstanceId,'freight_ai_token'=>$token];
                // Neuer Importablauf (Vertragsversion 3): kein canonical; gespeichert wird das geprüfte Ergebnis aus dem Entwurf.
                $_POST['excel_matrix_data']=$draft['canonical']??$draft['source'];
                (new OfferFreightSaveService())->handle($pdo,$offerId,$blockInstanceId,0);
            }
            if($action!=='recognize')throw new RuntimeException('Unbekannte KI-Importaktion.',422);
            foreach(self::FIELDS as $field){$value=$_POST[$field]??'';if(!is_string($value)||strlen($value)>($field==='excel_matrix_data'?1048576:500))throw new RuntimeException('Ungültige oder zu lange Importangabe.',422);$post[$field]=$value;}
            if(isset($_FILES['freight_ai_file'])&&($_FILES['freight_ai_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
                $f=$_FILES['freight_ai_file'];
                if($post['excel_matrix_data']!=='')throw new RuntimeException('Bitte entweder eine Datei oder eingefügten Text verwenden.',422);
                if(($f['error']??-1)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||!is_string($f['name']??null))throw new RuntimeException('Die Datei konnte nicht hochgeladen werden. Bitte Dateigröße und Server-Uploadlimit prüfen.',422);
                $isImage=(bool)preg_match('/\.(?:png|jpe?g|webp)$/iuD',$f['name']);
                $imageSelected=$isImage;
                $max=$isImage?FreightMatrixAiImage::MAX_BYTES:1048576;
                if(filesize($f['tmp_name'])>$max||(!$isImage&&!preg_match('/\.(?:csv|tsv|txt)$/iuD',$f['name'])))throw new RuntimeException('Bitte CSV/TSV/Text bis 1 MB oder einen PNG-/JPG-/WebP-Screenshot bis 8 MB auswählen.',422);
                $bytes=file_get_contents($f['tmp_name']);
                if($bytes===false)throw new RuntimeException('Die hochgeladene Datei konnte nicht gelesen werden.',422);
                if($isImage)$imageBytes=$bytes;else $post['excel_matrix_data']=$bytes;
            }
            // Frachttabelle aus dem Generator (Nutzerauftrag 25.11.2026): Angabenblock über der Tabelle vor der Erkennung entfernen.
            $post['excel_matrix_data']=\App\Services\FreightTableHeaderBlock::strip($post['excel_matrix_data']);
            if(array_key_exists('freight_destination_country',$_POST)) $post['freight_destination_country']=\App\Services\OfferFreightImportCountry::fromPost($_POST);
            $_SESSION['freight_import_draft_'.$offerId.'_'.$blockInstanceId]=$post;
            $basis=FreightMatrixImportSelection::fromRequest($post);
            if(!preg_match('/^[A-Z]{2}$/D',$post['freight_sender_country']))throw new RuntimeException('Bitte das Absenderland angeben.',422);
            $q=$pdo->prepare('SELECT code,name FROM freight_pallet_types WHERE code=? AND is_active=1');$q->execute([$post['freight_load_unit_code']]);$unit=$q->fetch(PDO::FETCH_ASSOC);
            if(!$unit)throw new RuntimeException('Bitte ein gültiges aktives Lademittel auswählen.',422);
            $snapshot=FreightMatrixAiDraft::snapshot($pdo,$offerId,$blockInstanceId);
            $attempts=array_values(array_filter($_SESSION['freight_matrix_ai_attempts']??[],static fn($at)=>is_int($at)&&$at>time()-60));
            if(count($attempts)>=5)throw new RuntimeException('Maximal fünf KI-Erkennungen pro Minute. Bitte kurz warten.',429);
            $_SESSION['freight_matrix_ai_attempts']=[...$attempts,time()];
            $ai=$this->ai??new FreightMatrixAiService();
            $context=['country_code'=>$post['freight_destination_country'] ?? $post['freight_sender_country'],'load_unit'=>$unit['name']];
            // Nutzerentscheidungen 09.11.2026 (E6, E10, E11): bei eingeschaltetem Schalter für alle Benutzer die Lageerkennung.
            if($this->layoutFlow??FreightMatrixAiService::layoutImportEnabled()){
                $zoneKind=$post['matrix_import_zone_kind'];
                if(!in_array($zoneKind,\App\Services\FreightMatrixLayoutImport::ZONE_KINDS,true))throw new RuntimeException('Bitte die Zonenangaben wählen.',422);
                $result=$imageBytes===null?$ai->extractLayout($post['excel_matrix_data'],$basis,$zoneKind,$context):$ai->extractLayoutImage($imageBytes,$basis,$zoneKind,$context);
            }else{
                $result=$imageBytes===null?$ai->extract($post['excel_matrix_data'],$basis,$context):$ai->extractImage($imageBytes,$basis,$context);
            }
            $result['preview']=\App\Services\OfferFreightImportCountry::apply($result['preview'],$post['freight_destination_country'] ?? null);
            if($imageBytes!==null){$post['excel_matrix_data']=$result['source'];$_SESSION['freight_import_draft_'.$offerId.'_'.$blockInstanceId]=$post;}
            // No database write here. Confirmation uses exactly this checked result, without another model call.
            $token=FreightMatrixAiDraft::remember($offerId,$blockInstanceId,$result+['source'=>$post['excel_matrix_data'],'post'=>$post,'snapshot'=>$snapshot]);
        }catch(RuntimeException $e){$error=$e->getMessage();}
        catch(Throwable){$error='Die KI-Erkennung ist derzeit nicht verfügbar. Es wurden keine Daten importiert.';}
        return $this->render('offers/freight-ai-preview',compact('offerId','blockInstanceId','error','result','token','post','imageSelected'));
    }
}
