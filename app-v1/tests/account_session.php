<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{AccountSession,TramStatsCredentials,Role};
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, password_hash TEXT, role TEXT, active INTEGER)');
$q=$p->prepare('INSERT INTO users VALUES (1,?,?,?,1)');
$q->execute(['test',password_hash('secret',PASSWORD_DEFAULT),'admin']);
$a=new AccountSession($p);
$i=(new TramStatsCredentials($p))->verify('test','secret');
if (!$i) throw new RuntimeException('Login failed');
function check(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); echo "OK: $label\n"; }
$s=$a->begin($i,'secret',1000);
check($a->resolve($s,1001)->role===Role::Admin,'admin');
$t=$s; check($a->resolve($t,4601)->role===Role::Guest && !isset($t['uid']),'idle expiry');
$t=$s; $t['last']=44199; check($a->resolve($t,44200)->role===Role::Guest,'absolute expiry');
$t=$s; check($a->resolve($t,999)->role===Role::Guest,'clock reversal');
$p->exec("UPDATE users SET role='viewer'");
check($a->resolve($s,1002)->role===Role::User,'role change');
$p->exec('UPDATE users SET active=0');
$t=$s; check($a->resolve($t,1003)->role===Role::Guest && !isset($t['uid']),'deactivation');
$p->exec('UPDATE users SET active=1');
check($a->resolve($t,1004)->role===Role::Guest,'no revival');
$q=$p->prepare('UPDATE users SET password_hash=?'); $q->execute([password_hash('new',PASSWORD_DEFAULT)]);
$t=$s; check($a->resolve($t,1005)->role===Role::Guest,'password change');
$p->exec('DELETE FROM users');
check($a->resolve($s,1006)->role===Role::Guest,'deleted account');
