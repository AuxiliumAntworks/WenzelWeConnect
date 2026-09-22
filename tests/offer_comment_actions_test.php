<?php
declare(strict_types=1);
require __DIR__.'/support/offer_comment_bootstrap.php';

function commentRequest(array $request): array {
    $process=proc_open([PHP_BINARY,__DIR__.'/support/offer_comment_request.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process)){throw new RuntimeException('Could not start isolated request.');}
    fwrite($pipes[0],json_encode($request));fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    commentSame(0,$code,'Request process: '.$err);
    return json_decode($out,true,512,JSON_THROW_ON_ERROR);
}
foreach (['note','comment'] as $kind) {
    $base=['path'=>'/system/offers/'.$kind.'-create/','post'=>['_csrf'=>'request-token','offer_id'=>11,'comment_text'=>'Größe &amp; Süd<br>Straße']];
    $result=commentRequest($base);
    $rows=$result[$kind==='note'?'notes':'leads'];
    commentSame(1,count($rows),'Successful '.$kind.' stores exactly one item.');
    commentSame("Größe & Süd\nStraße",$rows[0][$kind==='note'?'note_text':'description'],'Actual HTTP and persistence normalization.');
    commentSame('/system/offers/show?id=11&offer_'.$kind.'_saved=1&'.($kind==='note'?'note_id':'lead_id').'=1#offer-comments',$result['redirect'],'Successful PRG location.');
    commentSame(302,$result['status'],'Successful redirect status.');
    commentSame($kind==='note'?0:1,count($result['entries']),'Only comments create lead history.');
    commentSame($kind==='note'?0:1,count($result['leads']),'Note does not create a lead.');
    if($kind==='comment') {
        commentSame('https://example.test/system/offers/show?id=11',json_decode($rows[0]['metadata_json'],true)['offer_link'],'HTTP supplies canonical offer URL.');
    }
    $editor=$base;$editor['post']['comment_text']='{"blocks":[{"type":"paragraph","data":{"text":"Österreich<br>Straße"}}]}';
    $result=commentRequest($editor);
    commentSame("Österreich\nStraße",$result[$kind==='note'?'notes':'leads'][0][$kind==='note'?'note_text':'description'],'Legacy editor submission.');
    $empty=$base;$empty['post']['comment_text']='{"time":1,"blocks":[],"version":"2.31.6"}';$result=commentRequest($empty);
    commentSame('/system/offers/show?id=11&offer_'.$kind.'_error=empty#offer-comments',$result['redirect'],'Empty editor document rejected before storage.');
    commentSame([], $result['notes']+$result['leads']+$result['entries'],'Empty request writes nothing.');
    $badToken=$base;$badToken['post']['_csrf']='wrong';$result=commentRequest($badToken);
    commentSame(419,$result['status'],'Real CSRF helper rejects wrong token.');
    commentSame([], $result['notes']+$result['leads']+$result['entries'],'CSRF failure writes nothing.');
    foreach (['logged_in'=>'login-required','allowed'=>'permission-required'] as $flag=>$error) {
        $denied=$base;$denied[$flag]=false;$result=commentRequest($denied);
        commentSame($error,$result['error'],'Route access check: '.$flag);
        commentSame([], $result['schema_calls'],'Access denied before schema work.');
    }
    $invalid=$base;$invalid['post']['offer_id']=0;$result=commentRequest($invalid);
    commentSame([400,'Angebot fehlt.'],[$result['status'],$result['body']],'Invalid offer ID rejected.');
    $missing=$base;$missing['post']['offer_id']=999;$result=commentRequest($missing);
    commentSame('/system/offers/show?id=999&offer_'.$kind.'_error=failed#offer-comments',$result['redirect'],'Missing offer follows existing error redirect.');
    $failed=$base;$failed['failure']=$kind==='note'?'INSERT INTO offer_notes':'INSERT INTO lead_entries';$result=commentRequest($failed);
    commentSame('/system/offers/show?id=11&offer_'.$kind.'_error=failed#offer-comments',$result['redirect'],'Write failure follows existing error redirect.');
    commentSame([], $result['notes']+$result['leads']+$result['entries'],'Failed request leaves no partial comment.');
    commentSame([], $result['audit'],'Failed request emits no success event.');
    $get=$base;$get['method']='GET';$result=commentRequest($get);
    commentSame(false,$result['matched'],'Only POST route registered.');
}
echo "offer comment actions test passed\n";
