<?php
declare(strict_types=1);
namespace Vozaky;

final class SessionAuthenticator
{
    public function __construct(private SessionLookup $lookup){}
    /** Token must come from a trusted server-side session transport, never a URL. */
    public function resolve(mixed $token): SessionIdentity
    {
        $guest=new SessionIdentity(Role::Guest);
        if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/',$token))return $guest;
        $row=$this->lookup->find(hash('sha256',$token));
        if($row===null)return $guest;
        $role=match($row['role']??null){'admin'=>Role::Admin,'viewer'=>Role::User,default=>Role::Guest};
        $id=$row['id']??null;$name=$row['username']??null;
        if($role===Role::Guest||(!is_int($id)&&!is_string($id))||!preg_match('/\A[1-9][0-9]*\z/',(string)$id)||!is_string($name)||$name==='')return $guest;
        return new SessionIdentity($role,(string)$id,$name);
    }
}
