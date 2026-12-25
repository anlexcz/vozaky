<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\Role;
use Vozaky\AccessPolicy;
use Vozaky\AccessDenied;
$p=new AccessPolicy();$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException($label);$count++;}
foreach(Role::cases() as $role){
    check($p->canView($role,true),'public '.$role->value);
    check($p->canView($role,false)===($role!==Role::Guest),'private '.$role->value);
    foreach(['personal','breaks','notes'] as $permission){
        check($p->allows($role,$permission)===($role!==Role::Guest),$permission.' '.$role->value);
    }
    foreach(['kilometers','import','update','delete','publish','graphics','raw','storage_diagnostics'] as $permission){
        check($p->allows($role,$permission)===($role===Role::Admin),$permission.' '.$role->value);
    }
    check(!$p->allows($role,'unknown'),'deny unknown '.$role->value);
    try{$p->requirePermission($role,'delete');$allowed=true;}catch(AccessDenied){$allowed=false;}
    check($allowed===($role===Role::Admin),'require '.$role->value);
}
echo "$count access policy checks passed\n";
