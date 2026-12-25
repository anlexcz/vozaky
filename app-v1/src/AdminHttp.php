<?php
declare(strict_types=1);
namespace Vozaky;

final class AdminHttp
{
    public function __construct(private AdminApi $api) {}

    public function handle(SessionIdentity $identity, string $method, array $query, array $headers, string $raw, string $origin, string $csrf): array
    {
        $error = static fn(int $status): array => ['status'=>$status,'body'=>['error'=>'Invalid HTTP request.'],'headers'=>['Cache-Control'=>'no-store','Content-Type'=>'application/json; charset=utf-8','X-Content-Type-Options'=>'nosniff']];
        if ($identity->role !== Role::Admin) return $error($identity->role === Role::Guest ? 401 : 403);
        $action = $query['action'] ?? null;
        if (!is_string($action)) return $error(400);
        if ($method === 'GET') {
            $body = $query;
            foreach (['line','order'] as $key) {
                if (isset($body[$key])) {
                    $v = filter_var($body[$key], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                    if ($v === false) return $error(400);
                    $body[$key] = $v;
                }
            }
        } elseif ($method === 'POST') {
            if ($csrf === '' || ($headers['origin'] ?? '') !== $origin || !hash_equals($csrf, (string)($headers['x-csrf-token'] ?? ''))) return $error(403);
            if (strtolower(trim(explode(';', (string)($headers['content-type'] ?? ''))[0])) !== 'application/json') return $error(415);
            if (strlen($raw) > 48*1024*1024+65536) return $error(413);
            try {
                $decoded = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
                if (!$decoded instanceof \stdClass) return $error(400);
                $body = (array)$decoded;
            } catch (\JsonException) { return $error(400); }
        } else return $error(405);
        return $this->api->handle($identity, $method, $action, $body);
    }
}
