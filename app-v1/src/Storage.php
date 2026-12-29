<?php
declare(strict_types=1);
namespace Vozaky;

use RuntimeException;

final class Storage
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private StoragePaths $paths) {}

    /** Internal service. Caller must enforce administrator authorization. */
    public function save(string $raw, bool $update=false, ?string $expectedHash=null): array
    {
        $r=(new Validator())->validate($raw);
        if (!$r['valid']) return ['status'=>'invalid','validation'=>$r];
        $id=$r['identity'];
        return $this->locked(function() use($raw,$update,$expectedHash,$id,$r){
            $p=$this->paths->path($id['date'],$id['line'],$id['order'],true);
            $old=$this->readPath($p);
            $data=json_decode($raw,false,512,JSON_THROW_ON_ERROR);
            if ($old!==null) {
                $previous=null;
                try {$previous=json_decode($this->read($id['date'],$id['line'],$id['order'])['json'],false,512,JSON_THROW_ON_ERROR);} catch (RuntimeException|\JsonException $e) {}
                $data->public=$previous?->public ?? false;
                if ($previous!==null && $this->encode($data)===$this->encode($previous)) return ['status'=>'duplicate','hash'=>hash('sha256',$old)];
                if (!$update) return ['status'=>'conflict','hash'=>hash('sha256',$old)];
                if ($expectedHash===null || !hash_equals(hash('sha256',$old),$expectedHash)) return ['status'=>'stale'];
            } else {
                if ($update) return ['status'=>'missing'];
                $data->public=false;
            }
            $bytes=$this->encode($data);
            $this->write($p,$bytes);
            return ['status'=>$old===null?'created':'updated','hash'=>hash('sha256',$bytes),'validation'=>$r];
        });
    }

    /** Administrative recovery metadata; never used by the viewer. */
    public function inspectStored(string $date,int $line,int $order): ?array
    {
        $raw=$this->readPath($this->paths->path($date,$line,$order));
        if ($raw===null) return null;
        return ['json'=>$raw,'hash'=>hash('sha256',$raw)];
    }

    public function read(string $date,int $line,int $order): ?array
    {
        $raw=$this->readPath($this->paths->path($date,$line,$order));
        if ($raw===null) return null;
        $r=(new Validator())->validate($raw);
        if (!$r['valid'] || $r['identity']['date']!==$date || $r['identity']['line']!==$line || $r['identity']['order']!==$order) {
            throw new RuntimeException('Poškozený soubor nebo nesoulad identity.');
        }
        return ['json'=>$raw,'hash'=>hash('sha256',$raw)];
    }

    public function setPublic(string $date,int $line,int $order,bool $public,string $expectedHash): array
    {
        return $this->locked(function()use($date,$line,$order,$public,$expectedHash){
            $old=$this->read($date,$line,$order);
            if ($old===null) return ['status'=>'missing'];
            if (!hash_equals($old['hash'],$expectedHash)) return ['status'=>'stale'];
            $d=json_decode($old['json'],false,512,JSON_THROW_ON_ERROR);
            $d->public=$public;$bytes=$this->encode($d);
            $this->write($this->paths->path($date,$line,$order),$bytes);
            return ['status'=>'updated','hash'=>hash('sha256',$bytes)];
        });
    }

    public function delete(string $date,int $line,int $order,string $expectedHash): array
    {
        return $this->locked(function()use($date,$line,$order,$expectedHash){
            $old=$this->inspectStored($date,$line,$order);
            if ($old===null) return ['status'=>'missing'];
            if (!hash_equals($old['hash'],$expectedHash)) return ['status'=>'stale'];
            if (!unlink($this->paths->path($date,$line,$order))) throw new RuntimeException('Mazání selhalo.');
            return ['status'=>'deleted'];
        });
    }

    private function readPath(string $p): ?string
    {
        if (!file_exists($p)) return null;
        $raw=@file_get_contents($p,false,null,0,self::MAX_BYTES+1);
        if ($raw===false) throw new RuntimeException('Čtení selhalo.');
        if (strlen($raw)>self::MAX_BYTES) throw new RuntimeException('Soubor překračuje limit velikosti.');
        return $raw;
    }
    private function encode(object $d): string
    {
        return json_encode($d,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
    }
    /** Consistent read across cooperating application writers. */
    public function readSnapshot(callable $fn): array
    {
        return $this->locked($fn, LOCK_SH);
    }

    private function locked(callable $fn,int $mode=LOCK_EX): array
    {
        $p=$this->paths->root().DIRECTORY_SEPARATOR.'.write.lock';
        if (is_link($p) || (file_exists($p)&&!is_file($p))) throw new RuntimeException('Neplatný zámek.');
        $h=fopen($p,'c+b');
        if ($h===false) throw new RuntimeException('Nelze otevřít zámek.');
        try {
            if (PHP_OS_FAMILY !== 'Windows' && !chmod($p,0600)) throw new RuntimeException('Nelze zabezpečit zámek.');
            if (!flock($h,$mode)) throw new RuntimeException('Nelze zamknout úložiště.');
            clearstatcache();
            return $fn();
        } finally {flock($h,LOCK_UN);fclose($h);}
    }
    private function write(string $p,string $bytes): void
    {
        if (strlen($bytes)>self::MAX_BYTES) throw new RuntimeException('Soubor překračuje limit velikosti.');
        $tmp=dirname($p).DIRECTORY_SEPARATOR.'.tmp-'.bin2hex(random_bytes(16));
        $h=fopen($tmp,'xb');
        if ($h===false) throw new RuntimeException('Nelze vytvořit dočasný soubor.');
        try {
            try {
                if (PHP_OS_FAMILY !== 'Windows' && !chmod($tmp,0600)) throw new RuntimeException('Nelze zabezpečit soubor.');
                if (fwrite($h,$bytes)!==strlen($bytes) || !fflush($h) || !fsync($h)) throw new RuntimeException('Zápis selhal.');
            } finally {fclose($h);}
            if (!rename($tmp,$p)) throw new RuntimeException('Nahrazení souboru selhalo.');
        } finally {if (file_exists($tmp)) unlink($tmp);}
    }
}
