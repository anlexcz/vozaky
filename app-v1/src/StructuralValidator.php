<?php
declare(strict_types=1);
namespace Vozaky;

use JsonException;
use Opis\JsonSchema\Validator;
use Opis\JsonSchema\Errors\ErrorFormatter;
use RuntimeException;

final class StructuralValidator
{
    private object $schema;
    public function __construct()
    {
        $raw = file_get_contents(dirname(__DIR__).'/schema/vozaky-1.0.schema.json');
        if ($raw === false) { throw new RuntimeException('Schéma není dostupné.'); }
        $this->schema = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array{valid:bool,errors:list<array{code:string,path:string,message:string}>} */
    public function validate(string $json): array
    {
        try {
            $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return ['valid'=>false,'errors'=>[['code'=>'invalid_json','path'=>'','message'=>'Neplatný JSON: '.$e->getMessage()]]];
        }
        // Defaults are documentation, not permission to insert missing fields.
        $validator = new Validator();
        $validator->parser()->setOption('allowDefaults', false);
        $validator->setMaxErrors(100);
        $validator->setStopAtFirstError(false);
        $result = $validator->validate($data, $this->schema);
        if ($result->isValid()) { return ['valid'=>true,'errors'=>[]]; }
        $errors = [];
        foreach ((new ErrorFormatter())->format($result->error(), true) as $path => $messages) {
            foreach ((array)$messages as $message) {
                $errors[] = ['code'=>'schema_violation','path'=>(string)$path,'message'=>(string)$message];
            }
        }
        return ['valid'=>false,'errors'=>$errors ?: [['code'=>'schema_violation','path'=>'','message'=>'JSON neodpovídá schématu.']]];
    }
}
