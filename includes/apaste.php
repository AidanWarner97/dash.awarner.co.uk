<?php

declare(strict_types=1);

require_once __DIR__ . '/project_settings.php';

function apaste_api_url(string $url): string
{
    $url = rtrim(trim($url), '/');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !empty($parts['path'])) {
        throw new InvalidArgumentException('The aPaste API URL must be an HTTPS origin without a path or credentials.');
    }
    return $url;
}

function apaste_save_connection(array $input): void
{
    if (!updates_writes_enabled()) throw new RuntimeException('Dashboard writes are disabled.');
    $changes = [];
    if (!dashboard_environment_is_external('APASTE_API_URL')) {
        $changes['APASTE_API_URL'] = apaste_api_url((string) ($input['api_url'] ?? ''));
    }
    $token = trim((string) ($input['api_token'] ?? ''));
    if ($token !== '') {
        if (dashboard_environment_is_external('APASTE_API_TOKEN')) throw new RuntimeException('The API key is managed by the server environment and cannot be changed here.');
        if (!preg_match('/\A[0-9a-f]{64}\z/', $token)) throw new InvalidArgumentException('The API key must be 64 lowercase hexadecimal characters.');
        $changes['APASTE_API_TOKEN'] = $token;
    }
    if ($changes === []) throw new RuntimeException('The API connection is managed by the server environment.');
    project_settings_write_environment($changes);
}

function apaste_size(int $bytes): string
{
    if ($bytes < 1024) return number_format($bytes) . ' B';
    if ($bytes < 1048576) return number_format($bytes / 1024, 1) . ' KiB';
    if ($bytes < 1073741824) return number_format($bytes / 1048576, 1) . ' MiB';
    return number_format($bytes / 1073741824, 1) . ' GiB';
}

function apaste_date(string $value): string
{
    $time = strtotime($value);
    return $time === false ? 'Unknown' : gmdate('j M Y, H:i', $time) . ' UTC';
}

function apaste_request(string $method, string $path, ?array $payload = null, bool $raw = false): array|string
{
    $base = apaste_api_url((string) (getenv('APASTE_API_URL') ?: 'https://paste.awarner.co.uk'));
    $token = trim((string) (getenv('APASTE_API_TOKEN') ?: ''));
    if (!preg_match('/\A[0-9a-f]{64}\z/', $token)) {
        throw new RuntimeException('Configure APASTE_API_TOKEN on the dashboard server.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required for aPaste.');
    }
    $handle = curl_init($base . '/api/v1' . $path);
    if ($handle === false) throw new RuntimeException('Could not initialise the aPaste connection.');
    $body = '';
    $headers = ['Accept: application/json', 'Authorization: Bearer ' . $token];
    if ($payload !== null) $headers[] = 'Content-Type: application/json';
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 20 * 1024 * 1024) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    if ($payload !== null) curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    $success = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if ($success === false) throw new RuntimeException('Could not reach the aPaste API over HTTPS, or its response exceeded the size limit.');
    if ($status === 204) return [];
    if ($raw && $status >= 200 && $status < 300) return $body;
    try {
        $result = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('The aPaste API returned invalid JSON.', 0, $error);
    }
    if (!is_array($result)) throw new RuntimeException('The aPaste API returned an invalid response.');
    if ($status < 200 || $status >= 300) {
        $message = is_string($result['error'] ?? null) ? $result['error'] : 'Unexpected API error.';
        throw new RuntimeException('aPaste API (' . $status . '): ' . $message);
    }
    return $result;
}
