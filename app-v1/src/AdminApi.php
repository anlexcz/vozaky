<?php
declare(strict_types=1);
namespace Vozaky;

/** Transport-independent API. Identity must be resolved on every request.
 * HTTP adapter must enforce same-origin/CSRF before invoking mutations.
 */
final class AdminApi
{
    public function __construct(private Storage $storage,private Catalog $catalog){}
    public function handle(SessionIdentity $identity,string $method,string $action,array $body=[]):array
    {
        if($identity->role!==Role::Admin)return $this->response($identity->role===Role::Guest?401:403,['error'=>'Přístup odepřen.']);
        $methods=['catalog'=>'GET','detail'=>'GET','graphics'=>'GET','mileage'=>'GET','day_mileage'=>'GET','validate'=>'POST','import'=>'POST','update'=>'POST','publish'=>'POST','delete'=>'POST'];
        if(!isset($methods[$action]))return $this->response(404,['error'=>'Neznámá akce.']);
        if($method!==$methods[$action])return $this->response(405,['error'=>'Nepovolená metoda.']);
        $service=new AuthorizedCirculations($this->storage,$this->catalog,$identity->role);
        try{
            if($action==='catalog')return $this->response(200,$service->catalog());
            if(in_array($action,['validate','import','update'],true)){
                $json=$body['json']??null;
                if(!is_string($json)||strlen($json)>8*1024*1024)return $this->response(400,['error'=>'Neplatný nebo příliš velký JSON.']);
                if($action==='validate'){$v=(new ImportPreview($this->storage))->inspect($json);return $this->response($v['valid']?200:422,$v);}
                return $this->storageResponse($service->save($json,$action==='update',$action==='update'?$this->hash($body):null));
            }
            if($action==='day_mileage'){
                if(!is_string($body['date']??null))throw new \InvalidArgumentException();
                return $this->response(200,$service->dayMileage($body['date']));
            }
            $date=$body['date']??null;$line=$body['line']??null;$order=$body['order']??null;
            if(!is_string($date)||!is_int($line)||!is_int($order)||$line<1||$order<1||$line>2147483647||$order>2147483647)throw new \InvalidArgumentException();
            if($action==='mileage'){
                $r=$service->mileage($date,$line,$order);
                return $r===null?$this->response(404,['error'=>'Vozák nenalezen.']):$this->response(200,$r);
            }
            if($action==='graphics'){
                (new AccessPolicy())->requirePermission($identity->role,'graphics');
                $d=$service->detail($date,$line,$order);
                if($d===null)return $this->response(404,['error'=>'Vozák nenalezen.']);
                $out=array_intersect_key($d,array_flip(['version','date','lines','order']));
                $out['trips']=[];
                foreach($d['trips'] as $trip){
                    $t=array_intersect_key($trip,array_flip(['id','line']));
                    $t['stops']=array_map(static fn(array $s):array=>array_intersect_key($s,array_flip(['name','time','arrival','events'])),$trip['stops']);
                    $out['trips'][]=$t;
                }
                return $this->response(200,['data'=>$out]);
            }
            if($action==='detail'){
                $r=$this->storage->inspectStored($date,$line,$order);
                if($r!==null){
                    $v=(new Validator())->validate($r['json']);
                    $valid=$v['valid'] && $v['identity']['date']===$date && $v['identity']['line']===$line && $v['identity']['order']===$order;
                    if(!$valid)return $this->response(200,['invalid'=>true,'raw'=>mb_convert_encoding($r['json'],'UTF-8','UTF-8'),'hash'=>$r['hash'],'data'=>['date'=>$date,'lines'=>[$line],'order'=>$order,'public'=>false,'trips'=>[]]]);
                }
                return $r===null?$this->response(404,['error'=>'Vozák nenalezen.']):$this->response(200,['data'=>json_decode($r['json'],true,512,JSON_THROW_ON_ERROR),'hash'=>$r['hash']]);
            }
            $hash=$this->hash($body);
            if($action==='publish'){
                if(!is_bool($body['public']??null))throw new \InvalidArgumentException();
                return $this->storageResponse($service->setPublic($date,$line,$order,$body['public'],$hash));
            }
            return $this->storageResponse($service->delete($date,$line,$order,$hash));
        }catch(\InvalidArgumentException $e){return $this->response(400,['error'=>'Neplatné parametry.']);}
        catch(\RuntimeException|\JsonException $e){return $this->response(500,['error'=>'Operaci nelze dokončit.']);}
    }
    private function hash(array $body):string
    {
        $hash=$body['hash']??null;
        if(!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/',$hash))throw new \InvalidArgumentException();
        return $hash;
    }
    private function storageResponse(array $r):array
    {
        return $this->response(match($r['status']){
            'created'=>201,'updated','deleted','duplicate'=>200,'invalid'=>422,'missing'=>404,'conflict','stale'=>409,default=>500
        },$r);
    }
    private function response(int $status,array $body):array{return ['status'=>$status,'body'=>$body,'headers'=>['Cache-Control'=>'no-store','Content-Type'=>'application/json; charset=utf-8','X-Content-Type-Options'=>'nosniff']];}
}
