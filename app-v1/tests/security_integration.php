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
// F.2C: exercise the same AccountSession implementation used by web.php.
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, password_hash TEXT, role TEXT, active INTEGER)');
$passwordHash=password_hash('test-password',PASSWORD_DEFAULT);
$stmt=$db->prepare('INSERT INTO users VALUES (1,?,?,?,1)');
$stmt->execute(['integration',$passwordHash,'admin']);
$account=new Vozaky\AccountSession($db);
$identity=(new Vozaky\TramStatsCredentials($db))->verify('integration','test-password');
check($identity!==null,'real credentials');
$session=$account->begin($identity,'test-password',1000);
$api=new Vozaky\AdminApi($s,$c);
$http=new Vozaky\AdminHttp($api);
$id=['date'=>$d->date,'line'=>(string)$line,'order'=>'58'];
$read=function()use($account,&$session,$http,$id){
    return $http->handle($account->resolve($session,1001),'GET',['action'=>'detail']+$id,[],'','http://vozaky.local',$session['csrf']);
};
check($read()['status']===200,'real session admin API');
$db->exec("UPDATE users SET role='viewer'");
check($read()['status']===403,'real session demotion API');
$model=(new AuthorizedCirculations($s,$c,$account->resolve($session,1001)->role))->timetable($d->date,$line,58);
check(!str_contains((new Vozaky\TimetableRenderer())->render($model),'mileage-summary'),'real session viewer HTML');
$db->exec("UPDATE users SET role='admin'");
check($read()['status']===200,'real session promotion API');
$db->exec('UPDATE users SET active=0');
$oldCsrf=$session['csrf'];
check($read()['status']===401 && !isset($session['uid']) && $session['csrf']!==$oldCsrf,'real session revoked and csrf rotated');
$db->exec('UPDATE users SET active=1');
check($read()['status']===401,'real session reactivation does not revive');
$session=$account->begin($identity,'test-password',1000);
$stmt=$db->prepare('UPDATE users SET password_hash=?');
$stmt->execute([password_hash('changed',PASSWORD_DEFAULT)]);
check($read()['status']===401,'real session password change');
$stmt->execute([$passwordHash]);
check($read()['status']===401,'real session password restoration does not revive');
$session=$account->begin($identity,'test-password',1000);
$db->exec('ALTER TABLE users RENAME TO unavailable_users');
$failed=false;
try{$read();}catch(PDOException $e){$failed=true;}
check($failed,'real account lookup outage fails before API');
$db->exec('ALTER TABLE unavailable_users RENAME TO users');
check($read()['status']===200,'real session database recovery');
echo "$n security integration checks passed\n";
}finally{cleanup($b);}
