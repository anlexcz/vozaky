<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{SessionLookup,SessionAuthenticator,Role};
final class FakeLookup implements SessionLookup {
    public array $rows=[];public int $calls=0;public bool $fail=false;
    public function find(string $hash):?array{$this->calls++;if($this->fail)throw new RuntimeException('offline');return $this->rows[$hash]??null;}
}
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$l=new FakeLookup();$a=new SessionAuthenticator($l);$token=str_repeat('a',64);$hash=hash('sha256',$token);
foreach([null,[],123,'',str_repeat('A',64),$token."\n"] as $bad)check($a->resolve($bad)->role===Role::Guest,'malformed token');
check($l->calls===0,'no lookup for malformed');
check($a->resolve($token)->role===Role::Guest,'unknown session');
$l->rows[$hash]=['id'=>'18446744073709551615','username'=>'test','role'=>'viewer'];
$i=$a->resolve($token);check($i->role===Role::User,'viewer');check($i->id==='18446744073709551615','unsigned id preserved');
$l->rows[$hash]['role']='admin';check($a->resolve($token)->role===Role::Admin,'admin');
$l->rows[$hash]['role']='other';check($a->resolve($token)->role===Role::Guest,'unknown role');
$l->rows[$hash]['role']='viewer';$l->rows[$hash]['id']='0';check($a->resolve($token)->role===Role::Guest,'invalid id');
unset($l->rows[$hash]);check($a->resolve($token)->role===Role::Guest,'revoked session');
$l->fail=true;try{$a->resolve($token);$failed=false;}catch(RuntimeException $e){$failed=true;}check($failed,'backend failure propagated');
echo "$n session checks passed\n";
