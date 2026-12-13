<?php

namespace App\Services\Bpjs;

use App\Support\Security\PiiRedactor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LZCompressor\LZString;
use Throwable;

class BaseBridgingV3
{
    public string $ver;

    public string $baseUrl;

    public string $finalUrl = '';

    public string $cID;

    public string $cSecret;

    public string $user_key;

    public string $signature;

    public string $timestamp;

    public string $dekripsi_key;

    public string $method = 'GET';

    protected array|string|null $parameter = [];

    public array $header = [];

    public array $setup = [];

    public mixed $response = null;

    public ?string $errorMessage = null;

    public ?string $errorCode = null;

    public function __construct()
    {
        $this->ver = (string) config('services.bpjs_v3.api_ver');
        $this->baseUrl = rtrim((string) config('services.bpjs_v3.base_url'), '/');
        $this->cID = (string) config('services.bpjs_v3.cons_id');
        $this->cSecret = (string) config('services.bpjs_v3.secret_key');
        $this->user_key = (string) config('services.bpjs_v3.user_key');

        $this->refreshSecurityContext();

        $this->setup = [
            'verify' => (bool) config('services.bpjs_v3.verify_ssl', true),
            'connect_timeout' => 5,
            'timeout' => max(5, (int) config('services.bpjs_v3.timeout', 20)),
        ];
    }

    protected function refreshSecurityContext(): void
    {
        $this->timestamp = (string) time();

        $this->signature = base64_encode(
            hash_hmac('sha256', $this->cID.'&'.$this->timestamp, $this->cSecret, true)
        );

        $contentType = $this->header['Content-Type'] ?? 'application/x-www-form-urlencoded';

        $this->header = [
            'Content-Type' => $contentType,
            'X-cons-id' => $this->cID,
            'X-timestamp' => $this->timestamp,
            'X-signature' => $this->signature,
            'user_key' => $this->user_key,
            'Accept' => 'application/json',
        ];

        $this->dekripsi_key = $this->cID.$this->cSecret.$this->timestamp;
    }

    public function setUpUrl(array|string $module, array|string|null $param = [], string $method = 'GET'): static
    {
        if (is_array($module)) {
            $segments = array_map(fn ($s) => $this->sanitizeSegment((string) $s), $module);
            $module = implode('/', array_filter($segments, fn ($s) => $s !== ''));
        } else {
            $parts = explode('/', str_replace('\\', '/', $module));
            $segments = array_map(fn ($s) => $this->sanitizeSegment($s), $parts);
            $module = implode('/', array_filter($segments, fn ($s) => $s !== ''));
        }

        $this->finalUrl = $this->baseUrl.'/'.$module;
        $this->parameter = $param;
        $this->method = strtoupper($method);

        return $this;
    }

    protected function sanitizeSegment(string $segment): string
    {
        $clean = str_replace(['..', "\0", '?', '#'], '', trim($segment));

        return trim($clean, '/');
    }

    public function exec(): bool
    {
        try {
            if (empty($this->finalUrl)) {
                $this->errorCode = '500';
                $this->errorMessage = 'URL BPJS belum diset';

                return false;
            }

            // Always generate fresh timestamp & signature per outbound call
            $this->refreshSecurityContext();

            $raw = $this->execute();

            $this->response = json_decode($raw);

            if (
                ! is_null($this->response) &&
                isset($this->response->response) &&
                is_string($this->response->response) &&
                $this->response->response !== ''
            ) {
                $this->response->response = self::stringDecrypt(
                    $this->dekripsi_key,
                    $this->response->response
                );
            }

            $this->writeLog();

            return $this->validateResponse();
        } catch (Throwable $e) {
            $this->errorCode = '500';
            $this->errorMessage = $e->getMessage();

            Log::error('BPJS Bridging Error', [
                'url' => $this->finalUrl,
                'method' => $this->method,
                'parameter' => PiiRedactor::redact($this->parameter),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function execute(): string
    {
        $http = Http::withHeaders($this->header)
            ->withOptions($this->setup);

        return match ($this->method) {
            'POST' => $http->withBody(
                is_array($this->parameter) ? json_encode($this->parameter) : (string) $this->parameter,
                $this->header['Content-Type'] ?? 'application/x-www-form-urlencoded'
            )->post($this->finalUrl)->body(),

            'PUT' => $http->withBody(
                is_array($this->parameter) ? json_encode($this->parameter) : (string) $this->parameter,
                $this->header['Content-Type'] ?? 'application/x-www-form-urlencoded'
            )->put($this->finalUrl)->body(),

            'DELETE' => $http->withBody(
                is_array($this->parameter) ? json_encode($this->parameter) : (string) $this->parameter,
                $this->header['Content-Type'] ?? 'application/x-www-form-urlencoded'
            )->delete($this->finalUrl)->body(),

            default => $http->get(
                $this->finalUrl,
                is_array($this->parameter) ? $this->parameter : []
            )->body(),
        };
    }

    protected function validateResponse(): bool
    {
        if (! isset($this->response->metaData)) {
            $this->errorCode = '500';
            $this->errorMessage = 'Tidak dapat menghubungkan dengan server BPJS';

            return false;
        }

        if ((string) $this->response->metaData->code === '200') {
            $this->errorCode = null;
            $this->errorMessage = null;

            return true;
        }

        $this->errorCode = (string) ($this->response->metaData->code ?? '500');
        $this->errorMessage = (string) ($this->response->metaData->message ?? 'Terjadi kesalahan');

        return false;
    }

    public function getResponse(): mixed
    {
        if (! empty($this->response) && isset($this->response->response) && empty($this->errorCode)) {
            return $this->response->response;
        }

        return (object) [];
    }

    public function getMetaData(): object
    {
        return (object) [
            'code' => (string) ($this->errorCode ?? ($this->response->metaData->code ?? '200')),
            'message' => (string) ($this->errorMessage ?? ($this->response->metaData->message ?? 'Sukses')),
        ];
    }

    public function getError(): array
    {
        return [
            'code' => $this->errorCode ?? '500',
            'message' => $this->errorMessage ?? 'Terjadi kesalahan',
        ];
    }

    public function getParam(): array|string|null
    {
        return $this->parameter;
    }

    public function getDebugHeadersSafe(): array
    {
        return [
            'x_cons_id' => $this->header['X-cons-id'] ?? null,
            'x_timestamp' => $this->header['X-timestamp'] ?? null,
            'user_key_masked' => $this->maskValue($this->header['user_key'] ?? null),
            'x_signature_present' => ! empty($this->header['X-signature']) ? 'yes' : 'no',
        ];
    }

    public function getFinalOutboundPayload(): array|string|null
    {
        return $this->parameter;
    }

    public function getFinalOutboundQueryParams(): array|string|null
    {
        if ($this->method !== 'GET') {
            return null;
        }

        return $this->parameter;
    }

    protected function maskValue(?string $value): ?string
    {
        return PiiRedactor::maskString($value);
    }

    protected function writeLog(): void
    {
        $decodedParam = is_string($this->parameter)
            ? (json_decode($this->parameter, true) ?? '[STRING_PAYLOAD]')
            : $this->parameter;

        Log::info('BPJS Bridging Log', [
            'url' => $this->finalUrl,
            'method' => $this->method,
            'metaData' => $this->response->metaData ?? null,
            'parameter' => PiiRedactor::redact($decodedParam),
        ]);
    }

    public static function stringDecrypt(string $key, string $string): mixed
    {
        $encrypt_method = 'AES-256-CBC';

        $key_hash = hex2bin(hash('sha256', $key));
        $iv = substr(hex2bin(hash('sha256', $key)), 0, 16);

        $output = openssl_decrypt(
            base64_decode($string),
            $encrypt_method,
            $key_hash,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($output === false) {
            return (object) [];
        }

        $output = LZString::decompressFromEncodedURIComponent($output);

        return json_decode($output) ?? (object) [];
    }

    public static function stringEncrypt(string $key, mixed $data): string
    {
        $json = is_string($data) ? $data : json_encode($data);
        $compressed = LZString::compressToEncodedURIComponent($json);
        $key_hash = hex2bin(hash('sha256', $key));
        $iv = substr($key_hash, 0, 16);
        $encrypted = openssl_encrypt($compressed, 'AES-256-CBC', $key_hash, OPENSSL_RAW_DATA, $iv);

        return base64_encode($encrypted);
    }
}
