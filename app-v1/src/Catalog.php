<?php
declare(strict_types=1);
namespace Vozaky;

final class Catalog
{
    public function __construct(private StoragePaths $paths) {}

    /** Internal service only; authorization must precede exposing results. */
    public function scan(?string $date=null, ?int $line=null, ?int $order=null): array
    {
        if ($date !== null) $this->paths->path($date,1,1);
        if (($line !== null && $line<1) || ($order !== null && $order<1)) {
            throw new \InvalidArgumentException('Neplatný filtr.');
        }
        $root=$this->paths->root().DIRECTORY_SEPARATOR.'vozaky';
        $entries=[];$issues=[];
        foreach ($this->children($root,'/^[0-9]{4}$/D') as $year) {
            if ($date!==null && $year!==substr($date,0,4)) continue;
            $yp=$root.DIRECTORY_SEPARATOR.$year;
            foreach ($this->children($yp,'/^(0[1-9]|1[0-2])$/D') as $month) {
                if ($date!==null && $month!==substr($date,5,2)) continue;
                $mp=$yp.DIRECTORY_SEPARATOR.$month;
                foreach ($this->children($mp,'/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D') as $day) {
                    if ($date!==null && $day!==$date) continue;
                    if (substr($day,0,7)!=="$year-$month") continue;
                    $dp=$mp.DIRECTORY_SEPARATOR.$day;
                    foreach ($this->children($dp,'/^[1-9][0-9]*-[1-9][0-9]*\.json$/D',false) as $name) {
                        $relative="$year/$month/$day/$name";
                        try {
                            [$l,$o]=explode('-',substr($name,0,-5));
                            if ((string)(int)$l!==$l || (string)(int)$o!==$o) throw new \RuntimeException('Identita mimo rozsah.');
                            $path=$this->paths->path($day,(int)$l,(int)$o);
                            $raw=@file_get_contents($path,false,null,0,Storage::MAX_BYTES+1);
                            if ($raw===false) throw new \RuntimeException('Soubor nelze načíst.');
                            if (strlen($raw)>Storage::MAX_BYTES) throw new \RuntimeException('Soubor překračuje limit velikosti.');
                            $r=(new Validator())->validate($raw);
                            if (!$r['valid'] || $r['identity']['date']!==$day ||
                                $r['identity']['line']!==(int)$l || $r['identity']['order']!==(int)$o) {
                                throw new \RuntimeException('Neplatný JSON nebo nesoulad identity.');
                            }
                            $data=json_decode($raw,false,512,JSON_THROW_ON_ERROR);
                            $lines=array_map('intval',$data->lines);
                            if ($line!==null && !in_array($line,$lines,true)) continue;
                            if ($order!==null && $order!==(int)$o) continue;
                            $entries[]=['date'=>$day,'line'=>(int)$l,'lines'=>$lines,'order'=>(int)$o,
                                'public'=>$data->public,'status'=>$r['status']];
                        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $e) {
                            $issues[]=['file'=>$relative,'message'=>$e->getMessage()];
                        }
                    }
                }
            }
        }
        usort($entries,static fn($a,$b)=>strcmp($b['date'],$a['date']) ?: ($a['line']<=>$b['line']) ?: ($a['order']<=>$b['order']));
        return ['entries'=>$entries,'dates'=>array_values(array_unique(array_column($entries,'date'))),'issues'=>$issues];
    }

    private function children(string $dir,string $pattern,bool $directories=true): array
    {
        if (is_link($dir) || !is_dir($dir)) return [];
        $names=scandir($dir);
        if ($names===false) throw new \RuntimeException('Nelze načíst adresář katalogu.');
        return array_values(array_filter($names,static function($name) use($dir,$pattern,$directories){
            if (!preg_match($pattern,$name)) return false;
            $path=$dir.DIRECTORY_SEPARATOR.$name;
            return !is_link($path) && ($directories?is_dir($path):is_file($path));
        }));
    }
}
