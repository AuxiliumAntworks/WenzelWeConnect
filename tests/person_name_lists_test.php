<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/PersonNameService.php';
use App\Services\PersonNameService as Names;
function namesCheck(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$rows = [
 ['id'=>4,'first_name'=>'Zoe','last_name'=>'Zimmer','email'=>'z@example.test'],
 ['id'=>2,'first_name'=>'Jörg','last_name'=>'Müller','email'=>'j@example.test','is_active'=>0],
 ['id'=>3,'first_name'=>'Anna','last_name'=>'müller','email'=>'a@example.test'],
 ['id'=>1,'first_name'=>'Eva','last_name'=>'Änder','email'=>'e@example.test'],
 ['id'=>5,'name'=>'Öster, Franz','email'=>'f@example.test'],
];
$before=$rows;
$sorted=Names::forList($rows);
namesCheck(array_column($sorted,'id')===[1,3,2,5,4],'German alphabet, surname then given name, ignore case and active status');
namesCheck($rows===$before,'Never mutate source names');
namesCheck(array_values($sorted)[2]['name']==='Müller, Jörg','List format');
namesCheck(array_values($sorted)[2]['is_active']===0,'Inactive metadata preserved');
namesCheck(Names::admin(['name'=>'Müller, Jörg'])==='Müller, Jörg','Already formatted names remain intact');
namesCheck(Names::listLabel(['name'=>'Jörg Müller'])==='Müller, Jörg','Legacy full-name fallback');
namesCheck(Names::listLabel(['first_name'=>'Anna Maria','last_name'=>'von der Leyen','name'=>'old'])==='von der Leyen, Anna Maria','Structured compound names take precedence');
namesCheck(Names::listLabel(['first_name'=>'Jörg','last_name'=>'Müller','title'=>'Dr.'])==='Müller, Jörg (Dr.)','Titles follow name');
namesCheck(Names::listLabel(['first_name'=>'Madonna'])==='Madonna','Single name');
namesCheck(Names::listLabel(['email'=>'office@example.test'])==='office@example.test','Nameless email fallback');
namesCheck(Names::listLabel(['name'=>'Booking Seefracht','contact_role_code'=>'mailbox'])==='Booking Seefracht','Mailbox is not a person');
namesCheck(Names::display('Jörg','Müller')==='Jörg Müller','Correspondence format remains unchanged');
foreach (['Werner Moritz'=>'WM', 'Moritz, Werner'=>'WM', '  älis  özdemir  '=>'ÄÖ', 'Müller-Schmidt, Anna Maria'=>'AM', 'Madonna'=>'M', ''=>'—', '   '=>'—', 'Müller,'=>'M'] as $name=>$initials) {
 namesCheck(Names::initials($name)===$initials, 'Initials for '.$name);
}
namesCheck(array_column(Names::sorted([['id'=>8,'name'=>'Anna Müller'],['id'=>7,'name'=>'anna müller']]),'id')===[8,7],'Equal names retain stable order');
// Render a real permission/recipient form and inspect selected IDs, order and labels.
function page_start(...$args): void {}
function page_end(): void {}
function e($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="fixture">'; }
$users=$rows;$saved=false;$error='';$config=['user_ids'=>[2],'recipient_id'=>2];
ob_start();require __DIR__.'/../app/Views/sales-assignment/settings.php';$html=ob_get_clean();
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);
$options=$xpath->query('//select[@name="recipient_id"]/option');$ids=[];
foreach($options as $option){$ids[]=(int)$option->getAttribute('value');}
namesCheck($ids===[0,1,3,2,5,4],'Placeholder stays first, actual form options sorted');
namesCheck($xpath->query('//select/option[@selected]')->item(0)->getAttribute('value')==='2','Selected recipient preserved');
namesCheck($xpath->query('//input[@name="user_ids[]"][@checked]')->item(0)->getAttribute('value')==='2','Permission checkbox preserved');
namesCheck(str_contains($html,'Müller, Jörg'),'Actual form label uses surname first');
echo "person name list tests passed\n";
