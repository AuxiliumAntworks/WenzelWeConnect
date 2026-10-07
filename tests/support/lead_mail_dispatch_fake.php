<?php
declare(strict_types=1);
namespace App\Services;

// Loaded only by the disposable native test, before these integration classes autoload.
final class M365SenderService
{
    public static ?\Closure $beforeReturn=null;
    public static function context(\PDO $pdo,int $user,int $mailbox,array $actor=[]):array
    {
        if(self::$beforeReturn)(self::$beforeReturn)();
        return ['synthetic-sender@example.test','Synthetic sender','reply@example.test',[]];
    }
}
final class LeadMemoryMailTransport implements MailTransport
{
    public static bool $result=true;
    public static array $messages=[];
    public static ?\Closure $beforeTransport=null;
    public static function create(array $prepared):self
    {
        if(self::$beforeTransport)(self::$beforeTransport)();return new self();
    }
    public function send(MailMessage $message):bool
    {
        if(\App\Core\Database::pdo()->inTransaction())throw new \LogicException('External dispatch was incorrectly enclosed in a database transaction.');
        self::$messages[]=get_object_vars($message);
        return self::$result;
    }
}
