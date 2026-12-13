<?php

namespace App\SatuSehat\Http;

use App\SatuSehat\Contracts\HttpClientInterface;
use App\SatuSehat\Support\Config;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Laravel HTTP client implementation so outbound SATUSEHAT traffic supports SSL verification,
 * timeouts, redirect protection, and `Http::fake()` in automated feature tests.
 */
class HttpClient implements HttpClientInterface
{
    public function __construct(private readonly ?Config $config = null) {}

    public function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $opts = $this->config?->httpOptions() ?? [
            'timeout' => 20,
            'connect_timeout' => 5,
            'verify_ssl' => true,
        ];

        $parsedHeaders = $this->parseHeaders($headers);
        $contentType = $parsedHeaders['Content-Type'] ?? ($parsedHeaders['content-type'] ?? 'application/json');
        unset($parsedHeaders['Content-Type'], $parsedHeaders['content-type']);

        $pending = Http::timeout($opts['timeout'])
            ->connectTimeout($opts['connect_timeout'])
            ->withoutRedirecting()
            ->withOptions(['verify' => $opts['verify_ssl']])
            ->withHeaders($parsedHeaders);

        try {
            $upper = strtoupper($method);
            /** @var Response $response */
            if ($upper === 'GET') {
                $response = $pending->get($url);
            } elseif ($upper === 'DELETE') {
                $response = $pending->delete($url);
            } else {
                $response = $pending->withBody($body ?? '', $contentType)->send($upper, $url);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Koneksi SATUSEHAT gagal: '.$e->getMessage(), 0, $e);
        }

        $responseHeaders = [];
        foreach ($response->headers() as $k => $vals) {
            $responseHeaders[$k] = implode(', ', (array) $vals);
        }

        return [
            'status' => $response->status(),
            'body' => $response->body(),
            'headers' => $responseHeaders,
        ];
    }

    /**
     * Converts raw ["Key: Value"] header strings or associative arrays into a clean map.
     */
    private function parseHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $key => $value) {
            if (is_int($key) && is_string($value) && str_contains($value, ':')) {
                [$hName, $hVal] = explode(':', $value, 2);
                $map[trim($hName)] = trim($hVal);
            } elseif (is_string($key)) {
                $map[trim($key)] = trim((string) $value);
            }
        }

        return $map;
    }
}
