<?php
declare(strict_types=1);
namespace Vozaky;

/** Internal boundary. Role must be resolved from trusted authentication. */
final class AuthorizedCirculations
{
    private AccessPolicy $policy;
    public function __construct(private Storage $storage, private Catalog $catalog, private Role $role)
    {
        $this->policy=new AccessPolicy();
    }
    public function catalog(?string $date=null,?int $line=null,?int $order=null): array
    {
        $r=$this->catalog->scan($date,$line,$order);
        $entries=[];
        foreach($r['entries'] as $e){
            if(!$this->policy->canView($this->role,$e['public']))continue;
            if($this->role!==Role::Admin)$e=array_intersect_key($e,array_flip(['date','line','lines','order','public']));
            $entries[]=$e;
        }
        $out=['entries'=>$entries,'dates'=>array_values(array_unique(array_column($entries,'date')))];
        if($this->role===Role::Admin)$out['issues']=$r['issues'];
        return $out;
    }
    public function detail(string $date,int $line,int $order): ?array
    {
        try{$r=$this->storage->read($date,$line,$order);}
        catch(\RuntimeException $e){if($this->role===Role::Admin)throw $e;return null;}
        if($r===null)return null;
        $d=json_decode($r['json'],true,512,JSON_THROW_ON_ERROR);
        if(!$this->policy->canView($this->role,$d['public']))return null;
        if($this->role===Role::Admin)return $d;
        $out=array_intersect_key($d,array_flip(['version','date','lines','order','public']));
        if($this->role===Role::User && isset($d['note']))$out['note']=$d['note'];
        $out['trips']=[];
        foreach($d['trips'] as $trip){
            $t=['id'=>$trip['id'],'line'=>$trip['line'],'stops'=>[]];
            foreach($trip['stops'] as $stop){
                $s=array_intersect_key($stop,array_flip(['name','arrival','time']));
                if($this->role===Role::User && isset($stop['note']))$s['note']=$stop['note'];
                $allowed=['departure_start','departure_end','return_start','return_end','transfer_start','transfer_end','chain'];
                if($this->role===Role::User)$allowed=array_merge($allowed,['duty_start','duty_end','break_start','break_end']);
                $events=array_values(array_intersect($stop['events']??[],$allowed));
                if($events)$s['events']=$events;
                $t['stops'][]=$s;
            }
            $out['trips'][]=$t;
        }
        return $out;
    }
    /** Viewer read model. Visibility and field projection precede layout. */
    public function timetable(string $date,int $line,int $order): ?array
    {
        $data=$this->detail($date,$line,$order);
        if($data===null)return null;
        $model=(new TimetableBuilder())->build($data,$this->policy->allows($this->role,'personal'));
        if($this->policy->allows($this->role,'kilometers')){
            // Aggregate the very same snapshot used for the table.
            $model['mileage']=(new MileageAggregator())->summarize(
                json_encode($data,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)
            );
        }
        return $model;
    }
    public function mileage(string $date,int $line,int $order): ?array
    {
        $this->policy->requirePermission($this->role,'kilometers');
        $r=$this->storage->read($date,$line,$order);
        return $r===null?null:(new MileageAggregator())->summarize($r['json']);
    }
    public function dayMileage(string $date): array
    {
        $this->policy->requirePermission($this->role,'kilometers');
        return $this->storage->readSnapshot(function() use($date): array {
        $catalog=$this->catalog->scan($date);
        if ($catalog['issues']) throw new \RuntimeException('Neúplný katalog.');
        $jsons=(function() use($catalog,$date): \Generator {
            foreach($catalog['entries'] as $entry){
                $r=$this->storage->read($date,$entry['line'],$entry['order']);
                if($r===null) throw new \RuntimeException('Oběh během načítání zmizel.');
                yield $r['json'];
            }
        })();
        return (new MileageAggregator())->summarizeDay($date,$jsons);
        });
    }
    public function raw(string $date,int $line,int $order): ?array
    {
        $this->policy->requirePermission($this->role,'raw');
        return $this->storage->read($date,$line,$order);
    }
    public function save(string $json,bool $update=false,?string $hash=null): array
    {
        $this->policy->requirePermission($this->role,$update?'update':'import');
        return $this->storage->save($json,$update,$hash);
    }
    public function setPublic(string $date,int $line,int $order,bool $public,string $hash): array
    {
        $this->policy->requirePermission($this->role,'publish');
        return $this->storage->setPublic($date,$line,$order,$public,$hash);
    }
    public function delete(string $date,int $line,int $order,string $hash): array
    {
        $this->policy->requirePermission($this->role,'delete');
        return $this->storage->delete($date,$line,$order,$hash);
    }
}
