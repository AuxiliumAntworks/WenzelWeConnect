<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use RuntimeException;

/** Binds the payment subsection independently of the application's optional offer pilot. */
final class CustomerPaymentRequest
{
    public function __construct(private readonly PDO $pdo) {}

    public function resolve(int $actor,int $customer,array $query,array $input,array &$session,string $method,bool $edit,?array $offerContext=null): ?array
    {
        $store=new TenantCustomerPaymentTerms($this->pdo);
        if (!$store->enabled()) return null;
        $authority=new CustomerPaymentAuthority($this->pdo);
        $tenants=$authority->contexts($actor,$edit);
        if ($offerContext!==null) $tenants=array_values(array_filter($tenants,static fn(array $t):bool=>(int)$t['id']===$offerContext['tenant']));
        $tenant=(int)($query['payment_tenant']??$offerContext['tenant']??($tenants[0]['id']??0));
        $context=['actor'=>$actor,'tenant'=>$tenant,'customer'=>$customer,'tenants'=>$tenants,'legacy'=>false];
        $session['customer_payment_form_key']??=bin2hex(random_bytes(32));
        if ($method==='POST') {
            if (!array_key_exists('payment_context',$input) && !array_key_exists('payment_signature',$input)) {
                $tenant=$store->legacyTenant();
                if (isset($query['payment_tenant']) && (int)$query['payment_tenant']!==$tenant) throw new RuntimeException('Altes Formular gehört zu Wenzel.',409);
                $context['legacy']=true;
            } else {
                try { $signed=PermissionFormContext::verify((string)($input['payment_context']??''),(string)($input['payment_signature']??''),$session['customer_payment_form_key'],$actor); }
                catch (\DomainException $e) {
                    // A genuinely signed expired form may reach validation/recovery, never a write.
                    $payload=(string)($input['payment_context']??''); $signature=(string)($input['payment_signature']??'');
                    $expired=json_decode(base64_decode($payload,true)?:'',true);
                    if (strlen($payload)>2048 || !hash_equals(hash_hmac('sha256',$payload,$session['customer_payment_form_key']),$signature) || !is_array($expired) || ($expired['actor']??null)!==$actor || !is_int($expired['expires']??null) || $expired['expires']>=time()) throw new RuntimeException($e->getMessage(),409,$e);
                    $signed=$expired; $context['expired']=true;
                }
                if (($signed['type']??null)!=='customer_payment' || ($signed['customer']??null)!==$customer || !is_int($signed['tenant']??null) || !is_string($signed['expected']??null)) throw new RuntimeException('Ungültiger Zahlungsbedingungsbezug.',409);
                $tenant=$signed['tenant']; $context['expected']=$signed['expected'];
            }
        }
        if ($offerContext!==null && $tenant!==$offerContext['tenant']) throw new RuntimeException('Zahlungsbedingungen gehören nicht zum Arbeitsmandanten.',409);
        $authority->require($actor,$tenant,$edit);
        $context['tenant']=$tenant;
        foreach ($tenants as $t) if ((int)$t['id']===$tenant) $context['name']=$t['name'];
        return $context;
    }

    public function profiles(array $context,int $customer,string $secret): array
    {
        $store=new TenantCustomerPaymentTerms($this->pdo); $profiles=[];
        foreach ($context['tenants'] as $tenant) {
            $id=(int)$tenant['id']; $profile=$store->read($id,$customer);
            $fields=PermissionFormContext::sign(['type'=>'customer_payment','actor'=>$context['actor'],'tenant'=>$id,'customer'=>$customer,'expected'=>TenantCustomerPaymentTerms::version($profile)],$secret);
            // Preserve the existing initial defaults for new customers only.
            if ($customer===0) {
                $defaults=(new TenantCustomerDefaults($this->pdo))->load($id);
                $profile['payment_terms_days']=$defaults[TenantCustomerDefaults::KEYS[0]];
                $profile['invoice_cycle']=(string)$defaults[TenantCustomerDefaults::KEYS[1]];
            }
            $profiles[$id]=$profile+['fields'=>['payment_context'=>$fields['context'],'payment_signature'=>$fields['signature']]];
        }
        return $profiles;
    }

    public static function redirect(string $url,int $tenant): string
    {
        if (!str_starts_with($url,'/system/customers')) return $url;
        [$path,$fragment]=array_pad(explode('#',$url,2),2,'');
        return $path.(str_contains($path,'?')?'&':'?').'payment_tenant='.$tenant.($fragment!==''?'#'.$fragment:'');
    }
}
