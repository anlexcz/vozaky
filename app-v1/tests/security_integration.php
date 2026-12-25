<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{StoragePaths,Storage,Catalog,Role,AuthorizedCirculations,AccessDenied,SessionLookup,SessionAuthenticator};
final class TestSessions implements SessionLookup {
    public array $rows=[];public bool $offline=false;
    public function find(string $hash):?array {
        if($this->offline)throw new RuntimeException('offline');
        $r=$this->rows[$hash]??null;
        if(!$r||!$r['active']||$r['expires']<=time())return null;
        return $r;
    }
}
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function denied(callable $fn):bool{try{$fn();return false;}catch(AccessDenied){return true;}}
function cleanup(string $p):void{if(is_link($p)||is_file($p)){unlink($p);return;}if(is_dir($p)){foreach(scandir($p) as $n)if($n!=='.'&&$n!=='..')cleanup($p.DIRECTORY_SEPARATOR.$n);rmdir($p);}}
$b=sys_get_temp_dir().'/vozaky-security-'.bin2hex(random_bytes(8));mkdir($b);mkdir("$b/public");mkdir("$b/storage");
try{
$p=new StoragePaths("$b/storage","$b/public");$s=new Storage($p);$c=new Catalog($p);
$l=new TestSessions();$auth=new SessionAuthenticator($l);$token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
$l->rows[$hash]=['id'=>'1','username'=>'test','role'=>'admin','active'=>true,'expires'=>time()+3600];
$request=fn($t)=>new AuthorizedCirculations($s,$c,$auth->resolve($t)->role);
$d=json_decode(file_get_contents(__DIR__.'/fixtures/05-bp-deleny.json'));$d->date='2026-12-31';$d->order=58;$d->note='secret';$line=$d->trips[0]->line;$raw=json_encode($d);
$r=$request($token)->save($raw);check($r['status']==='created','admin import');
check($request($token)->raw($d->date,$line,58)!==null,'admin raw');
check($request(null)->detail($d->date,$line,58)===null,'anonymous private');
check($request('admin')->catalog()['dates']===[],'forged role');
$l->rows[$hash]['role']='viewer';
check(denied(fn()=>$request($token)->delete($d->date,$line,58,$r['hash'])),'downgrade delete');
check(denied(fn()=>$request($token)->raw($d->date,$line,58)),'downgrade raw');
$x=$request($token)->detail($d->date,$line,58);check($x!==null,'viewer private');
foreach($x['trips'] as $t)foreach($t['stops'] as $st)check(!array_key_exists('km',$st),'viewer no km');
$l->rows[$hash]['active']=false;
check($request($token)->detail($d->date,$line,58)===null,'disabled account');
check($request($token)->catalog()['entries']===[],'disabled catalog');
$l->rows[$hash]['active']=true;$l->rows[$hash]['expires']=time()-1;
check($request($token)->detail($d->date,$line,58)===null,'expired');
$l->rows[$hash]['expires']=time()+3600;$l->rows[$hash]['role']='unexpected';
check($request($token)->catalog()['dates']===[],'unknown role');
$l->rows[$hash]['role']='admin';
$request($token)->setPublic($d->date,$line,58,true,$r['hash']);
$x=$request(null)->detail($d->date,$line,58);check($x!==null&&!isset($x['note']),'public redacted');
foreach($x['trips'] as $t)foreach($t['stops'] as $st){
check(!array_key_exists('km',$st)&&!isset($st['note']),'public stop redacted');
check(!array_intersect($st['events']??[],['duty_start','duty_end','break_start','break_end']),'public events redacted');
}
unset($l->rows[$hash]);check(denied(fn()=>$request($token)->save($raw)),'revoked session');
$l->offline=true;try{$request($token);$failed=false;}catch(RuntimeException $e){$failed=true;}check($failed,'backend unavailable fails closed');
echo "$n security integration checks passed\n";
}finally{cleanup($b);}
