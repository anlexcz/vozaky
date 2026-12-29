<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{StoragePaths,Storage,Catalog,Role,SessionIdentity,AdminApi};
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-api-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$api=new AdminApi(new Storage($p),new Catalog($p));$admin=new SessionIdentity(Role::Admin,'1','test');
$call=fn($method,$action,$body=[])=>$api->handle($admin,$method,$action,$body);
foreach([Role::Guest,Role::User] as $role)foreach(['catalog','detail','graphics','mileage','day_mileage','validate','import','update','publish','delete'] as $action)check($api->handle(new SessionIdentity($role),'POST',$action)['status']===($role===Role::Guest?401:403),'authorization');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/05-bp-deleny.json'));$raw=json_encode($d);$id=['date'=>$d->date,'line'=>$d->trips[0]->line,'order'=>$d->order];
check($call('GET','import')['status']===405,'method');
check($call('POST','unknown')['status']===404,'unknown');
check($call('POST','validate',['json'=>'{}'])['status']===422,'invalid');
check($call('POST','validate',['json'=>$raw])['status']===200,'valid');
check($call('GET','catalog')['body']['entries']===[],'preview no write');
$r=$call('POST','import',['json'=>$raw]);check($r['status']===201,'import');$hash=$r['body']['hash'];
check($call('POST','import',['json'=>$raw])['body']['status']==='duplicate','duplicate');
check($call('GET','detail',$id)['body']['data']['public']===false,'private');
$g=$call('GET','graphics',$id);
check($g['status']===200 && $g['headers']['Cache-Control']==='no-store','graphics private admin');
check(array_keys($g['body'])===['data'],'graphics envelope');
$gd=$g['body']['data'];
check(!array_diff(array_keys($gd),['version','date','lines','order','trips']),'graphics root projection');
foreach($gd['trips'] as $trip)foreach($trip['stops'] as $stop)check(!array_diff(array_keys($stop),['name','time','arrival','events']),'graphics stop projection');
check($call('POST','graphics',$id)['status']===405,'graphics method');
check(abs($call('GET','mileage',$id)['body']['personal']['known_km']-9.0)<1e-9,'mileage API');
check($call('GET','day_mileage',['date'=>$id['date']])['body']['circulation_count']===1,'day API');
check($call('GET','day_mileage',['date'=>'invalid'])['status']===400,'invalid day');
check($call('POST','mileage',$id)['status']===405,'mileage method');
check($call('POST','publish',$id+['public'=>true])['status']===400,'missing hash');
check($call('POST','publish',$id+['public'=>true,'hash'=>str_repeat('0',64)])['status']===409,'stale');
$r=$call('POST','publish',$id+['public'=>true,'hash'=>$hash]);check($r['status']===200,'publish');$hash=$r['body']['hash'];
$d->note='changed';$raw=json_encode($d);
check($call('POST','import',['json'=>$raw])['status']===409,'conflict');
$r=$call('POST','update',['json'=>$raw,'hash'=>$hash]);check($r['status']===200,'update');
check($call('GET','detail',$id)['body']['data']['public']===true,'preserve visibility');
check($call('POST','delete',$id+['hash'=>$r['body']['hash']])['status']===200,'delete');
check($call('GET','detail',$id)['status']===404,'missing');
check($call('GET','mileage',$id)['status']===404,'missing mileage');
check($call('GET','graphics',$id)['status']===404,'missing graphics');
check($call('GET','catalog')['headers']['Cache-Control']==='no-store','cache');
$http=new Vozaky\AdminHttp($api);
$origin='http://vozaky.local';$csrf='test-token';
$headers=['origin'=>$origin,'x-csrf-token'=>$csrf,'content-type'=>'application/json'];
$q=['action'=>'validate'];
foreach([Role::Guest,Role::User] as $role)check($http->handle(new SessionIdentity($role),'POST',$q,$headers,'{',$origin,$csrf)['status']===($role===Role::Guest?401:403),'HTTP role before parse');
foreach(['origin','x-csrf-token'] as $key)check($http->handle($admin,'POST',$q,array_replace($headers,[$key=>'wrong']),'{}',$origin,$csrf)['status']===403,'HTTP origin or csrf');
check($http->handle($admin,'POST',$q,array_replace($headers,['content-type'=>'text/plain']),'{}',$origin,$csrf)['status']===415,'HTTP content type');
check($http->handle($admin,'POST',$q,$headers,'[ ]',$origin,$csrf)['status']===400,'HTTP object required');
check($http->handle($admin,'POST',$q,$headers,'{',$origin,$csrf)['status']===400,'HTTP malformed JSON');
check($http->handle($admin,'PUT',$q,$headers,'{}',$origin,$csrf)['status']===405,'HTTP method');
check($http->handle($admin,'GET',['action'=>'detail','line'=>'2147483648','order'=>'1'],$headers,'',$origin,$csrf)['status']===400,'HTTP ID range');
check($call('GET','detail',['date'=>'2026-12-25','line'=>2147483648,'order'=>1])['status']===400,'API ID range');

// H.6.2: complete lifecycle through the HTTP adapter in isolated storage.
$send=fn($method,$action,$body=[],$role=Role::Admin)=>$http->handle(
    new SessionIdentity($role),'GET'===$method?'GET':$method,
    ['action'=>$action]+($method==='GET'?$body:[]),$headers,
    $method==='GET'?'':json_encode($body,JSON_THROW_ON_ERROR),$origin,$csrf);
foreach([Role::Guest,Role::User] as $role)foreach(['mileage','day_mileage'] as $action){
    $r=$send('GET',$action,$id+['role'=>'admin'],$role);
    check($r['status']===($role===Role::Guest?401:403) && array_keys($r['body'])===['error'],'HTTP mileage denied');
    check($r['headers']['Cache-Control']==='no-store','denied cache');
}
// F.2B: transport boundary for every action and role, including forged role.
foreach([Role::Guest,Role::User] as $role)foreach(['catalog','detail','graphics','mileage','day_mileage','validate','import','update','publish','delete'] as $action)foreach(['GET','POST'] as $method){
    $r=$send($method,$action,$id+['role'=>'admin'],$role);
    check($r['status']===($role===Role::Guest?401:403),'all HTTP actions denied');
    check(array_keys($r['body'])===['error'],'no denied payload');
    check($r['headers']['Cache-Control']==='no-store' && $r['headers']['X-Content-Type-Options']==='nosniff','denied headers');
}
foreach([['action'=>['detail']],['action'=>'detail','line'=>['1']],['action'=>'detail','order'=>'1e2'],['action'=>'detail','line'=>'0']] as $query){
    $r=$http->handle($admin,'GET',$query,$headers,'',$origin,$csrf);
    check($r['status']===400 && $r['headers']['Cache-Control']==='no-store','malformed query');
}
foreach(['GET','POST','PUT','HEAD','OPTIONS'] as $method){
    $r=$http->handle($admin,$method,['action'=>'unknown'],$headers,'{}',$origin,$csrf);
    check(in_array($r['status'],[404,405],true) && $r['headers']['Cache-Control']==='no-store','unknown action or method');
}
$svc=fn($role)=>new Vozaky\AuthorizedCirculations(new Storage($p),new Catalog($p),$role);
$d->public=true;
$raw=json_encode($d,JSON_THROW_ON_ERROR);
check($send('POST','validate',['json'=>$raw])['status']===200,'lifecycle preview');
check($send('GET','catalog')['body']['entries']===[],'lifecycle preview read only');
$r=$send('POST','import',['json'=>$raw]);check($r['status']===201,'lifecycle import');$h=$r['body']['hash'];
check($svc(Role::Guest)->detail(...array_values($id))===null,'lifecycle private guest');
check($svc(Role::Guest)->catalog()['entries']===[],'lifecycle private catalog');
check($svc(Role::User)->detail(...array_values($id))!==null,'lifecycle private viewer');
check($send('POST','import',['json'=>$raw])['body']['status']==='duplicate','lifecycle duplicate');
$r=$send('POST','publish',$id+['public'=>true,'hash'=>$h]);check($r['status']===200,'lifecycle publish');$h=$r['body']['hash'];
$x=$svc(Role::Guest)->detail(...array_values($id));check($x!==null&&!isset($x['note']),'lifecycle public projection');
foreach($x['trips'] as $trip)foreach($trip['stops'] as $stop)check(!array_key_exists('km',$stop)&&!isset($stop['note'])&&!array_intersect($stop['events']??[],['duty_start','duty_end','break_start','break_end']),'lifecycle public redaction');
foreach([Role::Guest,Role::User,Role::Admin] as $role){
    $model=$svc($role)->timetable(...array_values($id));
    $html=(new Vozaky\TimetableRenderer())->render($model);
    check(str_contains($html,'mileage-summary')===($role===Role::Admin),'HTML mileage boundary');
    check(str_contains($html,'state-break')===($role!==Role::Guest),'HTML break boundary');
    check(str_contains($html,'state-personal')===($role!==Role::Guest),'HTML duty boundary');
}
$d->public=false;$d->note='lifecycle update';$raw=json_encode($d,JSON_THROW_ON_ERROR);
check($send('POST','update',['json'=>$raw,'hash'=>str_repeat('0',64)])['status']===409,'lifecycle stale update');
check($send('POST','update',['json'=>'{}','hash'=>$h])['status']===422,'lifecycle invalid update');
check($send('GET','detail',$id)['body']['hash']===$h,'lifecycle failed updates preserve bytes');
$r=$send('POST','update',['json'=>$raw,'hash'=>$h]);check($r['status']===200,'lifecycle update');$h=$r['body']['hash'];
check($send('GET','detail',$id)['body']['data']['public']===true,'lifecycle visibility preserved');
$r=$send('POST','publish',$id+['public'=>false,'hash'=>$h]);check($r['status']===200,'lifecycle hide');$h=$r['body']['hash'];
check($svc(Role::Guest)->detail(...array_values($id))===null,'lifecycle hidden again');
check($send('POST','delete',$id+['hash'=>$h],Role::User)['status']===403,'lifecycle viewer cannot delete');
check($send('POST','delete',$id+['hash'=>$h])['status']===200,'lifecycle delete');
check($send('GET','detail',$id)['status']===404,'lifecycle removed detail');
check($send('GET','catalog')['body']['entries']===[],'lifecycle removed catalog');
check($send('GET','day_mileage',['date'=>$id['date']])['body']['circulation_count']===0,'empty day');
check($send('GET','day_mileage',['date'=>$id['date']])['headers']['Cache-Control']==='no-store','day cache');
// VZ-06: invalid stored data remains inaccessible except for administrative recovery.
$r=$call('POST','import',['json'=>$raw]);check($r['status']===201,'recovery setup');
$path=$p->path($id['date'],$id['line'],$id['order']);
file_put_contents($path,'{}');$badHash=hash('sha256','{}');
check($call('POST','validate',['json'=>$raw])['body']['preview']['exists']===true,'invalid collision preview');
check($call('POST','import',['json'=>$raw])['status']===409,'invalid collision import');
$r=$call('GET','detail',$id);
check($r['status']===200 && $r['body']['invalid']===true && $r['body']['hash']===$badHash,'recovery detail');
check(count($call('GET','catalog')['body']['issues'])===1,'recovery catalog');
foreach([Role::Guest,Role::User] as $role){
    check($svc($role)->detail(...array_values($id))===null,'invalid hidden');
    check(!isset($svc($role)->catalog()['issues']),'invalid issues hidden');
}
check($call('POST','publish',$id+['public'=>true,'hash'=>$badHash])['status']!==200,'invalid cannot publish');
check($call('POST','update',['json'=>$raw,'hash'=>$badHash])['status']===200,'recovery update');
check($call('GET','detail',$id)['body']['data']['public']===false,'recovery private');
file_put_contents($path,'{}');
check($call('POST','delete',$id+['hash'=>$badHash])['status']===200,'recovery delete');
echo "$n admin API checks passed\n";
}finally{cleanup($b);}
