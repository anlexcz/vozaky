<?php
declare(strict_types=1);
namespace Vozaky;

/** Public validation entry point for import and other application consumers. */
final class Validator
{
    public function validate(string $json): array
    {
        $result = (new DutyValidator())->validate($json);
        $errors = $this->diagnostics($result['errors'], 'error');
        $warnings = $this->diagnostics($result['warnings'] ?? [], 'warning');
        $valid = $result['valid'];
        return [
            'valid'=>$valid,
            'status'=>!$valid ? 'invalid' : ($warnings ? 'warning' : 'valid'),
            'identity'=>$valid ? $result['identity'] : null,
            'errors'=>$errors,
            'warnings'=>$warnings,
            'error_count'=>count($errors),
            'warning_count'=>count($warnings),
        ];
    }

    private function diagnostics(array $items, string $severity): array
    {
        return array_map(static function(array $item) use ($severity): array {
            $message = match ($item['code']) {
                'schema_violation' => 'Hodnota neodpovídá datovému kontraktu JSON 1.0.',
                'invalid_json' => 'Soubor neobsahuje platný JSON.',
                default => $item['message'],
            };
            $diagnostic = [
                'severity'=>$severity,
                'code'=>$item['code'],
                'path'=>$item['path'] === '/' ? '' : $item['path'],
                'message'=>$message,
            ];
            if ($message !== $item['message']) {
                $diagnostic['detail'] = $item['message'];
            }
            return $diagnostic;
        }, $items);
    }
}
