<?php
declare(strict_types=1);
// CLI only. Never print file contents or credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 4) { fwrite(STDERR,"Usage: php audit-private.php STORAGE CONFIG PUBLIC\n"); exit(2); }
require dirname(__DIR__).'/vendor/autoload.php';
try {
    $paths = new Vozaky\StoragePaths($argv[1],$argv[3]);
    $config = realpath($argv[2]);
    $public = realpath($argv[3]);
    if ($config === false || !is_dir($config) || is_link($argv[2])) throw new RuntimeException('Invalid config directory');
    $norm = static fn(string $p): string => PHP_OS_FAMILY==='Windows' ? strtolower(str_replace('\\','/',$p)) : str_replace('\\','/',$p);
    $c=$norm($config); $w=$norm($public);
    if ($c===$w || str_starts_with($c,rtrim($w,'/').'/') || str_starts_with($w,rtrim($c,'/').'/')) throw new RuntimeException('Config overlaps public root');
    $issues=0; $count=0;
    $walk = function(string $path,string $label) use (&$walk,&$issues,&$count): void {
        $count++;
        if (is_link($path) || (!is_dir($path) && !is_file($path))) {
            echo "FAIL $label: unexpected file type\n"; $issues++; return;
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            $mode=fileperms($path);
            $expected=is_dir($path)?0700:0600;
            if ($mode===false || ($mode&07777)!==$expected) {
                echo "FAIL $label: expected ".decoct($expected)."\n"; $issues++;
            }
        }
        if (is_dir($path)) {
            $children=scandir($path);
            if ($children===false) { echo "FAIL $label: unreadable\n"; $issues++; return; }
            foreach ($children as $name) if ($name!=='.' && $name!=='..') $walk($path.DIRECTORY_SEPARATOR.$name,$label.'/'.preg_replace('/[^a-zA-Z0-9._-]/','?',$name));
        }
    };
    $walk($paths->root(),'storage');
    $walk($config,'config');
    foreach (['sessions','auth'] as $dir) if (!is_dir($paths->root().DIRECTORY_SEPARATOR.$dir)) { echo "FAIL missing $dir\n"; $issues++; }
    if (PHP_OS_FAMILY==='Windows') echo "Windows ACL not evaluated; inspect separately.\n";
    echo "Checked $count paths; $issues issues.\n";
    exit($issues?1:(PHP_OS_FAMILY==='Windows'?2:0));
} catch (Throwable $e) { fwrite(STDERR,"Audit could not complete. Check configured private paths.\n"); exit(2); }
