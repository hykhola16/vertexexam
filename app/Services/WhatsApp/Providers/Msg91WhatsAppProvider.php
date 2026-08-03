<?php

namespace App\Services\WhatsApp\Providers;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class Msg91WhatsAppProvider implements WhatsAppProvider
{
    public function sendMessage(string $phone, string $templateName, array $variables, array $context = []): array
    {
        return $this->sendTemplate($phone, [
            'name' => $templateName,
            'language' => config('services.whatsapp.template_language', 'en_US'),
        ], $variables, $context);
    }

    public function providerKey(): string
    {
        return 'msg91';
    }

    public function enabled(): bool
    {
        return (bool) config('services.whatsapp.msg91.enabled')
            && filled($this->authKey())
            && filled($this->integratedNumber());
    }

    public function sendTemplate(string $phone, array $template, array $bindings, array $context = []): array
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages([
                'whatsapp' => 'MSG91 WhatsApp provider is not fully configured.',
            ]);
        }

        $templateName = (string) $template['name'];
        $mappedTemplateName = (string) (config('services.whatsapp.msg91.template_ids.'.$templateName)
            ?: $templateName);
        $endpoint = $this->endpoint();
        $templateComponents = $this->mapTemplateVariables($templateName, $bindings, $context);

        $payload = [
            'integrated_number' => $this->integratedNumber(),
            'content_type' => 'template',
            'payload' => [
                'messaging_product' => 'whatsapp',
                'type' => 'template',
                'template' => [
                    'name' => $mappedTemplateName,
                    'language' => [
                        'code' => $this->languageCode($template),
                        'policy' => 'deterministic',
                    ],
                    'namespace' => $this->namespace(),
                    'to_and_components' => [[
                        'to' => [$phone],
                        'components' => $templateComponents,
                    ]],
                ],
            ],
        ];

        try {
            Log::info('MSG91 WhatsApp final payload prepared.', [
                'endpoint' => $endpoint,
                'template_name' => $mappedTemplateName,
                'authkey' => $this->maskSecret($this->authKey()),
                'payload' => $this->sanitizePayloadForLogs($payload, $templateName),
                'context' => $this->sanitizeContextForLogs($context),
            ]);

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'authkey' => $this->authKey(),
            ])
                ->acceptJson()
                ->timeout($this->timeout())
                ->post($endpoint, $payload);

            $responseBody = $response->json();
            $responseText = $response->body();
            $sanitizedResponse = $this->sanitizeResponseForLogs($responseBody, $responseText);

            if (! $response->successful()) {
                Log::warning('MSG91 WhatsApp request failed.', [
                    'endpoint' => $endpoint,
                    'template_name' => $mappedTemplateName,
                    'phone' => $this->maskPhone($phone),
                    'http_status' => $response->status(),
                    'response' => $sanitizedResponse,
                    'payload' => $this->sanitizePayloadForLogs($payload, $templateName),
                    'context' => $this->sanitizeContextForLogs($context),
                ]);

                throw new RuntimeException($this->buildFailureMessage(
                    $response->status(),
                    $responseText,
                    $templateName,
                    $mappedTemplateName
                ));
            }

            Log::info('MSG91 WhatsApp request succeeded.', [
                'endpoint' => $endpoint,
                'template_name' => $mappedTemplateName,
                'phone' => $this->maskPhone($phone),
                'http_status' => $response->status(),
                'response' => $sanitizedResponse,
                'context' => $this->sanitizeContextForLogs($context),
            ]);

            return [
                'success' => true,
                'request' => $payload,
                'response' => is_array($responseBody) ? $responseBody : ['raw' => $responseText],
                'message_id' => data_get($responseBody, 'data.0.message_id')
                    ?: data_get($responseBody, 'messages.0.id')
                    ?: data_get($responseBody, 'request_id'),
            ];
        } catch (Throwable $exception) {
            Log::error('MSG91 WhatsApp transport exception.', [
                'endpoint' => $endpoint,
                'template_name' => $mappedTemplateName,
                'phone' => $this->maskPhone($phone),
                'exception_class' => $exception::class,
                'message' => $this->isOtpTemplate($templateName) ? 'OTP delivery failed.' : $exception->getMessage(),
                'payload' => $this->sanitizePayloadForLogs($payload, $templateName),
                'context' => $this->sanitizeContextForLogs($context),
            ]);

            throw $exception;
        }
    }

    protected function mapTemplateVariables(string $templateName, array $variables, array $context = []): array
    {
        $payload = [];
        $otpValue = null;

        if ($templateName === 'vertex_otp_register') {
            $variables = array_slice($variables, 0, 1, true);
        }

        foreach ($variables as $key => $value) {
            $index = is_numeric($key) ? (int) $key : null;
            if ($index === null || $index < 1) {
                continue;
            }

            if ($templateName === 'vertex_otp_register' && $index === 1) {
                $otpValue = (string) $value;
            }

            $payload['body_'.$index] = [
                'type' => 'text',
                'value' => (string) $value,
            ];
        }

        if ($templateName === 'vertex_otp_register' && filled($otpValue)) {
            $payload['button_1'] = [
                'subtype' => 'url',
                'type' => 'text',
                'value' => $otpValue,
            ];
        }

        ksort($payload);

        return $payload;
    }

    protected function buildFailureMessage(int $status, string $responseText, string $templateName, string $mappedTemplateName): string
    {
        $responseText = $responseText !== '' ? $responseText : 'empty response body';

        if (
            $templateName === 'vertex_otp_register'
            && str_contains(strtolower($responseText), 'button at index 0 of type url requires a parameter')
        ) {
            return sprintf(
                'MSG91 request failed with status %s. OTP template "%s" on MSG91 still appears to have a URL button. Use a button-free OTP template and map it under the correct msg91_template_ids entry. Response: %s',
                $status,
                $mappedTemplateName,
                $responseText
            );
        }

        return sprintf(
            'MSG91 request failed with status %s. Response: %s',
            $status,
            $responseText
        );
    }

    protected function authKey(): string
    {
        return (string) (config('services.msg91.authkey')
            ?: config('services.whatsapp.msg91.auth_key')
            ?: '');
    }

    protected function integratedNumber(): string
    {
        return (string) (config('services.msg91.number')
            ?: config('services.whatsapp.msg91.sender_id')
            ?: '');
    }

    protected function endpoint(): string
    {
        return (string) (config('services.msg91.endpoint')
            ?: config('services.whatsapp.msg91.endpoint')
            ?: 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/');
    }

    protected function timeout(): int
    {
        return (int) (config('services.msg91.timeout') ?: 20);
    }

    protected function namespace(): string
    {
        return (string) (config('services.whatsapp.msg91.namespace')
            ?: config('services.whatsapp.meta_template_namespace')
            ?: '');
    }

    protected function languageCode(array $template): string
    {
        $language = (string) ($template['language'] ?? config('services.whatsapp.template_language', 'en_US'));
        $code = strtolower(strtok($language, '_') ?: 'en');

        return $code !== '' ? $code : 'en';
    }

    protected function sanitizePayloadForLogs(array $payload, string $templateName): array
    {
        $sanitized = $this->redactArray($payload, $this->isOtpTemplate($templateName));
        $phones = data_get($sanitized, 'payload.template.to_and_components.0.to', []);

        if (is_array($phones)) {
            data_set($sanitized, 'payload.template.to_and_components.0.to', array_map(
                fn ($phone) => $this->maskPhone((string) $phone),
                $phones
            ));
        }

        return $sanitized;
    }

    protected function sanitizeContextForLogs(array $context): array
    {
        return array_filter([
            'event' => Arr::get($context, 'event'),
            'request_id' => Arr::get($context, 'request_id') ?: Arr::get($context, 'correlation_id'),
        ], fn ($value) => filled($value));
    }

    protected function sanitizeResponseForLogs(mixed $responseBody, string $responseText): array
    {
        if (is_array($responseBody)) {
            return $this->redactArray($responseBody);
        }

        $trimmed = trim($responseText);

        if ($trimmed === '') {
            return [];
        }

        return [
            'raw' => substr($trimmed, 0, 160),
        ];
    }

    protected function redactArray(array $payload, bool $otpTemplate = false): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if ($this->shouldRedactKey($normalizedKey, $otpTemplate)) {
                $redacted[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $redacted[$key] = $this->redactArray($value, $otpTemplate);
                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }

    protected function shouldRedactKey(string $key, bool $otpTemplate = false): bool
    {
        if (in_array($key, ['otp', 'code', 'password', 'token', 'authorization', 'authkey', 'secret'], true)) {
            return true;
        }

        if (! $otpTemplate) {
            return false;
        }

        return preg_match('/\Abody_\d+\z/', $key) === 1
            || preg_match('/\Abutton_\d+\z/', $key) === 1;
    }

    protected function isOtpTemplate(string $templateName): bool
    {
        return $templateName === 'vertex_otp_register';
    }

    protected function maskSecret(string $secret): string
    {
        $length = strlen($secret);

        if ($length <= 8) {
            return str_repeat('*', max(4, $length));
        }

        return substr($secret, 0, 4).str_repeat('*', max(4, $length - 8)).substr($secret, -4);
    }

    protected function maskPhone(string $phone): string
    {
        $length = strlen($phone);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return substr($phone, 0, 2).str_repeat('*', max(4, $length - 4)).substr($phone, -2);
    }
}
