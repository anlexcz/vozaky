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
foreach([Role::Guest,Role::User] as $role)foreach(['catalog','detail','validate','import','update','publish','delete'] as $action)check($api->handle(new SessionIdentity($role),'POST',$action)['status']===($role===Role::Guest?401:403),'authorization');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/05-bp-deleny.json'));$raw=json_encode($d);$id=['date'=>$d->date,'line'=>$d->trips[0]->line,'order'=>$d->order];
check($call('GET','import')['status']===405,'method');
check($call('POST','unknown')['status']===404,'unknown');
check($call('POST','validate',['json'=>'{}'])['status']===422,'invalid');
check($call('POST','validate',['json'=>$raw])['status']===200,'valid');
check($call('GET','catalog')['body']['entries']===[],'preview no write');
$r=$call('POST','import',['json'=>$raw]);check($r['status']===201,'import');$hash=$r['body']['hash'];
check($call('POST','import',['json'=>$raw])['body']['status']==='duplicate','duplicate');
check($call('GET','detail',$id)['body']['data']['public']===false,'private');
check($call('POST','publish',$id+['public'=>true])['status']===400,'missing hash');
check($call('POST','publish',$id+['public'=>true,'hash'=>str_repeat('0',64)])['status']===409,'stale');
$r=$call('POST','publish',$id+['public'=>true,'hash'=>$hash]);check($r['status']===200,'publish');$hash=$r['body']['hash'];
$d->note='changed';$raw=json_encode($d);
check($call('POST','import',['json'=>$raw])['status']===409,'conflict');
$r=$call('POST','update',['json'=>$raw,'hash'=>$hash]);check($r['status']===200,'update');
check($call('GET','detail',$id)['body']['data']['public']===true,'preserve visibility');
check($call('POST','delete',$id+['hash'=>$r['body']['hash']])['status']===200,'delete');
check($call('GET','detail',$id)['status']===404,'missing');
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
echo "$n admin API checks passed\n";
}finally{cleanup($b);}
