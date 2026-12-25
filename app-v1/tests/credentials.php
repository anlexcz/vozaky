<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Vozaky\{TramStatsCredentials, Role};
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT UNIQUE, password_hash TEXT, role TEXT, active INTEGER)');
$insert = $pdo->prepare('INSERT INTO users VALUES (?, ?, ?, ?, ?)');
$hash = password_hash('test-password', PASSWORD_DEFAULT);
foreach ([[1,'admin',$hash,'admin',1],[2,'viewer',$hash,'viewer',1],[3,'disabled',$hash,'admin',0],[4,'unknown-role',$hash,'other',1],[5,'bad-hash','invalid','admin',1]] as $row) $insert->execute($row);
$auth = new TramStatsCredentials($pdo);
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK: $label\n";
}
$a = $auth->verify('admin','test-password');
check($a !== null && $a->role === Role::Admin && $a->id === '1' && $a->username === 'admin','admin identity');
check($auth->verify('viewer','test-password')?->role === Role::User,'viewer mapping');
foreach ([['admin','wrong'],['missing','test-password'],['disabled','test-password'],['unknown-role','test-password'],['bad-hash','test-password'],["admin' OR 1=1 --",'test-password'],['','test-password'],[str_repeat('a',401),'test-password'],['admin',str_repeat('a',4097)]] as $i => [$u,$p]) {
    check($auth->verify($u,$p) === null,'rejected case '.$i);
}
check($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() == 5,'no inserted or deleted users');
$pdo->exec('DROP TABLE users');
try { $auth->verify('admin','test-password'); } catch (PDOException) { echo "OK: database failure propagated\n"; exit(0); }
throw new RuntimeException('Database failure was not propagated');
