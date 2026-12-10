<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * HTTP client for the hosting copy, routed through the Node helper in
 * resources/sync-http-client.cjs so InfinityFree's JavaScript anti-bot
 * challenge is solved the same way a browser solves it.
 */
class InfinityFreeHttpClient
{
    private string $nodeBinary;

    private string $helperPath;

    public function __construct(?string $nodeBinary = null, string $helperPath = '')
    {
        $this->nodeBinary = $nodeBinary ?: (string) config('services.rattil_sync.node_binary', 'node');
        $this->helperPath = $helperPath !== '' ? $helperPath : resource_path('sync-http-client.cjs');
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $payload = json_encode([
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
        ]);

        $result = Process::timeout(180)->input($payload)->run([$this->nodeBinary, $this->helperPath]);

        if (! $result->successful()) {
            throw new RuntimeException(
                'Sync HTTP helper failed: '.mb_strimwidth(trim($result->errorOutput() ?: $result->output()), 0, 300)
            );
        }

        $decoded = json_decode($result->output(), true);

        if (! is_array($decoded) || ! isset($decoded['status'])) {
            throw new RuntimeException('Sync HTTP helper returned invalid output.');
        }

        if ((int) $decoded['status'] === 0) {
            throw new RuntimeException('Sync HTTP request failed: '.($decoded['error'] ?? 'network error'));
        }

        return [
            'status' => (int) $decoded['status'],
            'body' => (string) ($decoded['body'] ?? ''),
        ];
    }
}
