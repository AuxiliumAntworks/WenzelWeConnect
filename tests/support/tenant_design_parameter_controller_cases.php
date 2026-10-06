<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static int $actor=4;
 public static bool $viewAs=false;
 public static function requireLogin():void{}
 public static function requirePermission(string $permission):void{}
 public static function user():array{return ['id'=>self::$actor];}
 public static function isViewAsActive():bool{return self::$viewAs;}
 public static function isImpersonating():bool{return false;}
}}
namespace App\Core {final class Database {public static function pdo():\PDO{return $GLOBALS['pdo'];}public static function optionalPdo():?\PDO{return self::pdo();}}}
namespace App\Http {final class OfferModuleAccess {public static bool $ready=true;public static function requireReady():void{if(!self::$ready)throw new \RuntimeException('Synthetic module gate');}}}
namespace App\Http\Controller {abstract class AbstractController {
 protected function redirect(string $url,int $status=302):never{throw new \ParameterRedirect($url,$status);}
 protected function render(string $view,array $data=[]):string{$GLOBALS['parameterPanel']=\App\Tenancy\TenantDesignParameterContext::panel();return 'rendered';}
}}
namespace {
 final class ParameterRedirect extends RuntimeException{}
 function require_login():void{}
 function csrf_check():void{if(($_POST['_csrf']??'')!=='synthetic')throw new RuntimeException('CSRF');}
 $_ENV['TENANT_DESIGN_PARAMETERS']='1';$_SESSION=[];$_GET=['scope'=>'2'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
 $pdo->exec('INSERT INTO user_roles VALUES(4,1)');
 $controller=new App\Http\Controller\TenantDesignParameterController();
 repairAssert($controller->page('project-colors')==='rendered','Controller GET failed');
 $panel=$GLOBALS['parameterPanel'];$before=$service->load(4,2);
 $post=['_csrf'=>'synthetic','design_scope'=>'2','design_context'=>$panel['form']['context'],'design_signature'=>$panel['form']['signature'],'_design_controls_ready'=>'1','present'=>['project_action_color_accept'],'own'=>['project_action_color_accept'=>'1'],'project_action_color_accept'=>'#ABCDEF'];
 $_SERVER['REQUEST_METHOD']='POST';$_POST=$post;
 App\Http\OfferModuleAccess::$ready=false;$fails(fn()=>$controller->page('project-colors'),RuntimeException::class);
 repairAssert($service->load(4,2)['version']===$before['version'],'Technical gate bypassed before save');App\Http\OfferModuleAccess::$ready=true;
 try{$controller->page('project-colors');throw new RuntimeException('Missing redirect');}catch(ParameterRedirect $e){repairAssert(str_contains($e->getMessage(),'scope=2'),'Redirect lost tenant');}
 repairAssert($service->load(4,2)['effective']['project_action_color_accept']==='#ABCDEF','HTTP save failed');
 $controller->page('project-colors');repairAssert(http_response_code()===409,'Stale form replay accepted');
 $_POST=$post;$_POST['design_signature']='wrong';$controller->page('project-colors');repairAssert(http_response_code()===422,'Tampered signature accepted');
 $_POST=$post;$_GET=['scope'=>'1'];$controller->page('project-colors');repairAssert(http_response_code()===422,'Cross-tenant form accepted');
 $_GET=['scope'=>'2'];$_POST=$post;$_POST['_csrf']='wrong';$fails(fn()=>$controller->page('project-colors'),RuntimeException::class);
 $_SERVER['REQUEST_METHOD']='GET';$_POST=[];App\Auth\Auth::$actor=2;$response=$controller->page('project-colors');repairAssert(http_response_code()===403,'Unauthorized GET accepted');
 App\Auth\Auth::$actor=4;App\Auth\Auth::$viewAs=true;$controller->page('project-colors');repairAssert(http_response_code()===403,'View-as accepted');App\Auth\Auth::$viewAs=false;
 $image=(new App\Tenancy\TenantDesignParameterAssets($pdo,2))->store('main_logo',$png,'tenant-two.png');
 $mediaValues=$service->load(4,2)['own'];$mediaValues['asset:main_logo']=$image;
 $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=2')->execute([json_encode($mediaValues,JSON_THROW_ON_ERROR)]);
 $_GET=['scope'=>'2','key'=>'main_logo'];
 repairAssert($controller->media()===$png,'Protected profile media failed');
 $_GET['source']='base';repairAssert($controller->media()!==$png,'Inherited media preview used own asset');
 App\Auth\Auth::$actor=2;repairAssert($controller->media()===''&&http_response_code()===404,'Foreign media disclosed');
 unset($_GET['source']);
 App\Auth\Auth::$actor=4;$_GET=['scope'=>'1','key'=>'main_logo','v'=>$image];repairAssert($controller->media()!==$png,'Guessed media hash bypassed profile');
 $_GET=['scope'=>'2','mode'=>'pdf'];repairAssert($controller->page('design-patterns')==='rendered','PDF screen preview failed');
 $_GET['mode']='css';repairAssert(str_contains($controller->page('design-patterns'),'.tenant-design-paper'),'PDF preview stylesheet failed');
 $_ENV['TENANT_DESIGN_PARAMETERS']='0';$controller->page('project-colors');repairAssert(http_response_code()===404,'Inactive gate accepted');
 repairAssert(!App\Tenancy\TenantDesignParameterContext::active(),'Controller preview context leaked');
 echo "OK: controller save/reload, signed form, replay, tenant mismatch, CSRF, read denial, view-as and activation gate\n";
}
