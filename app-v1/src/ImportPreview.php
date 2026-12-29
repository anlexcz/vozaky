<?php
declare(strict_types=1);
namespace Vozaky;

final class ImportPreview
{
    public function __construct(private Storage $storage){}
    public function inspect(string $json):array
    {
        $v=(new Validator())->validate($json);
        $v['preview']=null;
        if(!$v['valid'])return $v;
        $d=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        $id=$v['identity'];
        $old=$this->storage->inspectStored($id['date'],$id['line'],$id['order']);
        $v['preview']=['date'=>$d['date'],'lines'=>$d['lines'],'order'=>$d['order'],
            'trips'=>count($d['trips']),'stops'=>array_sum(array_map(static fn($t)=>count($t['stops']),$d['trips'])),
            'exists'=>$old!==null,'public_on_import'=>false,'input_hash'=>hash('sha256',$json)];
        return $v;
    }
}
