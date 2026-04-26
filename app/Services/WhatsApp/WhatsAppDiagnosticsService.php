<?php

namespace App\Services\WhatsApp;

use App\Services\PlatformSettingsService;
use Illuminate\Support\Facades\Http;
use Throwable;

class WhatsAppDiagnosticsService
{
    public function diagnose(string $provider = 'msg91'): array
    {
        app(PlatformSettingsService::class)->applyRuntimeConfig();

        $provider = strtolower(trim($provider)) ?: 'msg91';
        $endpoint = (string) (config('services.msg91.endpoint')
            ?: config('services.whatsapp.msg91.endpoint')
            ?: 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/');
        $timeoutSeconds = 8;
        $connectTimeoutSeconds = 5;
        $targets = [
            'control_root' => 'https://control.msg91.com',
            'api_root' => 'https://api.msg91.com',
            'configured_endpoint' => $endpoint,
        ];

        $dns = $this->resolveDns('control.msg91.com');
        $curl = $this->curlSupport();
        $openssl = $this->openSslSupport();
        $targetResults = [];

        foreach ($targets as $label => $url) {
            $host = parse_url($url, PHP_URL_HOST);
            $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);

            $targetResults[$label] = [
                'url' => $url,
                'host' => $host,
                'port' => $port,
                'tcp' => $host ? $this->testTcpPort($host, $port) : [
                    'pass' => false,
                    'error' => 'Could not parse host from URL.',
                ],
                'https' => $this->testHttpsGet($url, $timeoutSeconds, $connectTimeoutSeconds),
            ];
        }

        return [
            'provider_argument' => $provider,
            'active_provider' => (string) config('services.whatsapp.active_provider', 'none'),
            'endpoint' => $endpoint,
            'sender_id' => (string) config('services.whatsapp.msg91.sender_id', ''),
            'auth_key' => $this->maskSecret((string) config('services.whatsapp.msg91.auth_key', '')),
            'curl' => $curl,
            'openssl' => $openssl,
            'dns' => $dns,
            'timeouts' => [
                'connect_timeout_seconds' => $connectTimeoutSeconds,
                'timeout_seconds' => $timeoutSeconds,
            ],
            'targets' => $targetResults,
            'final_verdict' => $this->determineVerdict(
                $endpoint,
                $dns,
                $curl,
                $openssl,
                $targetResults
            ),
        ];
    }

    public function determineVerdict(
        string $endpoint,
        array $dns,
        array $curl,
        array $openssl,
        array $targets
    ): string {
        if (! ($dns['pass'] ?? false)) {
            return 'dns_failed';
        }

        if (! ($curl['pass'] ?? false) || ! ($openssl['pass'] ?? false)) {
            return 'ssl_failed';
        }

        $configured = $targets['configured_endpoint'] ?? null;
        if (! $configured || ! filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return 'endpoint_wrong';
        }

        $httpsFailed = ! ($configured['https']['pass'] ?? false);
        $tcpFailed = ! ($configured['tcp']['pass'] ?? false);
        $curlErrno = (int) ($configured['https']['curl_errno'] ?? 0);

        if ($tcpFailed || ($httpsFailed && $curlErrno === 7)) {
            return 'network_blocked';
        }

        $status = $configured['https']['http_status'] ?? null;
        if ($status === 404) {
            return 'endpoint_wrong';
        }

        if ($httpsFailed && $curlErrno !== 0) {
            return 'ssl_failed';
        }

        return 'ok';
    }

    protected function resolveDns(string $host): array
    {
        try {
            $records = [];

            if (function_exists('dns_get_record')) {
                $records = array_merge(
                    dns_get_record($host, DNS_A) ?: [],
                    defined('DNS_AAAA') ? (dns_get_record($host, DNS_AAAA) ?: []) : []
                );
            }

            if ($records === [] && function_exists('gethostbynamel')) {
                $ipv4 = gethostbynamel($host) ?: [];
                $records = array_map(fn (string $ip) => ['ip' => $ip], $ipv4);
            }

            $ips = collect($records)
                ->map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null)
                ->filter()
                ->values()
                ->all();

            return [
                'pass' => $ips !== [],
                'host' => $host,
                'records' => $ips,
                'error' => $ips === [] ? 'No A/AAAA records resolved.' : null,
            ];
        } catch (Throwable $exception) {
            return [
                'pass' => false,
                'host' => $host,
                'records' => [],
                'error' => $exception->getMessage(),
                'exception_class' => $exception::class,
            ];
        }
    }

    protected function curlSupport(): array
    {
        if (! function_exists('curl_version')) {
            return [
                'pass' => false,
                'version' => null,
                'ssl_version' => null,
                'error' => 'cURL extension is not loaded.',
            ];
        }

        $version = curl_version();

        return [
            'pass' => true,
            'version' => $version['version'] ?? null,
            'ssl_version' => $version['ssl_version'] ?? null,
            'features' => $version['features'] ?? null,
            'error' => null,
        ];
    }

    protected function openSslSupport(): array
    {
        return [
            'pass' => extension_loaded('openssl'),
            'version_text' => defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : null,
            'error' => extension_loaded('openssl') ? null : 'PHP openssl extension is not loaded.',
        ];
    }

    protected function testTcpPort(string $host, int $port): array
    {
        $errno = 0;
        $error = null;
        $startedAt = microtime(true);
        $connection = @stream_socket_client(
            sprintf('tcp://%s:%d', $host, $port),
            $errno,
            $error,
            5,
            STREAM_CLIENT_CONNECT
        );
        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (is_resource($connection)) {
            fclose($connection);

            return [
                'pass' => true,
                'elapsed_ms' => $elapsedMs,
                'errno' => 0,
                'error' => null,
            ];
        }

        return [
            'pass' => false,
            'elapsed_ms' => $elapsedMs,
            'errno' => $errno,
            'error' => $error ?: 'TCP connection failed.',
        ];
    }

    protected function testHttpsGet(string $url, int $timeoutSeconds, int $connectTimeoutSeconds): array
    {
        $startedAt = microtime(true);

        try {
            $response = Http::acceptJson()
                ->timeout($timeoutSeconds)
                ->connectTimeout($connectTimeoutSeconds)
                ->withOptions([
                    'http_errors' => false,
                    'verify' => true,
                ])
                ->get($url);

            return [
                'pass' => true,
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'http_status' => $response->status(),
                'response_body_preview' => $this->previewBody($response->body()),
                'exception_class' => null,
                'curl_errno' => 0,
                'error' => null,
                'connect_timeout_seconds' => $connectTimeoutSeconds,
                'timeout_seconds' => $timeoutSeconds,
            ];
        } catch (Throwable $exception) {
            $details = $this->extractExceptionDetails($exception);

            return [
                'pass' => false,
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'http_status' => $details['http_status'],
                'response_body_preview' => $details['response_body_preview'],
                'exception_class' => $details['exception_class'],
                'curl_errno' => $details['curl_errno'],
                'error' => $details['error'],
                'connect_timeout_seconds' => $connectTimeoutSeconds,
                'timeout_seconds' => $timeoutSeconds,
            ];
        }
    }

    protected function extractExceptionDetails(Throwable $exception): array
    {
        $current = $exception;
        $httpStatus = null;
        $responseBody = null;
        $curlErrno = 0;

        do {
            if ($curlErrno === 0 && preg_match('/cURL error (\d+)/i', $current->getMessage(), $matches)) {
                $curlErrno = (int) $matches[1];
            }

            if (method_exists($current, 'getCode') && is_int($current->getCode()) && $current->getCode() > 0 && $httpStatus === null) {
                $httpStatus = $current->getCode() >= 100 && $current->getCode() <= 599 ? $current->getCode() : null;
            }

            if (method_exists($current, 'response') && $current->response) {
                $httpStatus ??= $current->response->status();
                $responseBody ??= $this->previewBody($current->response->body());
            }

            if (method_exists($current, 'getResponse') && $current->getResponse()) {
                $httpStatus ??= $current->getResponse()->getStatusCode();
                $responseBody ??= $this->previewBody((string) $current->getResponse()->getBody());
            }

            if (method_exists($current, 'getHandlerContext')) {
                $context = (array) $current->getHandlerContext();
                $curlErrno = $curlErrno ?: (int) ($context['errno'] ?? 0);
            }

            $current = $current->getPrevious();
        } while ($current);

        return [
            'exception_class' => $exception::class,
            'curl_errno' => $curlErrno,
            'http_status' => $httpStatus,
            'response_body_preview' => $responseBody,
            'error' => $exception->getMessage(),
        ];
    }

    protected function previewBody(?string $body): ?string
    {
        if ($body === null || $body === '') {
            return null;
        }

        $singleLine = preg_replace('/\s+/', ' ', trim($body)) ?: '';

        return mb_strlen($singleLine) > 220
            ? mb_substr($singleLine, 0, 220).'...'
            : $singleLine;
    }

    protected function maskSecret(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '(empty)';
        }

        if (mb_strlen($value) <= 8) {
            return str_repeat('*', mb_strlen($value));
        }

        return mb_substr($value, 0, 4).str_repeat('*', max(4, mb_strlen($value) - 8)).mb_substr($value, -4);
    }
}
