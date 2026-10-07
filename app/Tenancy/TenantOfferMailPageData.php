<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailSenderService,MailTransportFactory,OfferApprovalService,SettingsReader,TenantMailConfiguration,TenantMailTemplateStore};
use PDO;

/** Existing PDF-mail view contract captured together with recipients, templates and signed offer state. No HTTP activation. */
final class TenantOfferMailPageData
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor,int $tenant,int $id,string $workspace,string $secret,array $input=[]): array
    {
        return (new TenantOfferMailPreparation($this->pdo))->within($actor,$tenant,$id,'pdf',
            function(array $offer,array $user,array $prepared)use($actor,$tenant,$id,$workspace,$secret,$input):array{
                $pdo=$this->pdo;
                return TenantMailTemplateStore::within($pdo,$tenant,function()use($pdo,$actor,$tenant,$id,$workspace,$secret,$input,$offer,$prepared):array{
                    if(!TenantMailConfiguration::active($pdo)&&$tenant!==TenantMailTemplateStore::legacyTenantId($pdo))throw new \DomainException('Mandantenbezogene Mailgestaltung ist noch nicht freigeschaltet.');
                    if(!OfferApprovalService::customerSendAllowed($offer,$pdo,$actor,false))return ['error'=>'approval','id'=>$id];
                    $parties=(new TenantOfferMailParties($pdo))->inSnapshot($actor,$tenant,$id,$input);
                    $s=$pdo->prepare('SELECT id,name,email,reply_to_email FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC);
                    $expected=(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id);
                    return $parties+['error'=>'','id'=>$id,'tenant'=>$tenant,'mailMode'=>'pdf',
                        'replyToDefault'=>MailSenderService::replyTo($user),
                        'archiveBcc'=>trim(SettingsReader::offer($pdo,'offer_mail_archive_bcc','')),
                        'subjectDefault'=>$prepared['subjectDefault'],'bodyDefault'=>$prepared['bodyDefault'],
                        'transportLabel'=>MailTransportFactory::offerLabel(),
                        'userCopyEnabled'=>SettingsReader::offer($pdo,'offer_mail_user_copy_enabled','1')==='1',
                        'userCopyPrefix'=>SettingsReader::offer($pdo,'offer_mail_user_copy_subject_prefix','Kundenmail: '),
                        'logs'=>(new TenantOfferMailHistory($pdo))->inSnapshot($actor,$tenant,$id),
                        'mailForm'=>TenantOfferMailForm::sign($actor,$tenant,$id,$workspace,$expected,$secret)];
                });
            });
    }
}
