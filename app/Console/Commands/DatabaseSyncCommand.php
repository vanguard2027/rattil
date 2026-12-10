<?php

namespace App\Console\Commands;

use App\Services\DatabaseSyncService;
use App\Services\InfinityFreeHttpClient;
use Illuminate\Console\Command;

class DatabaseSyncCommand extends Command
{
    protected $signature = 'rattil:db-sync {direction : pull (hosting -> local) or push (local -> hosting)} {--force : skip the empty-remote guard on pull}';

    protected $description = 'Sync database rows with the hosting copy via the protected sync endpoint';

    public function handle(DatabaseSyncService $sync): int
    {
        $direction = $this->argument('direction');

        if (! in_array($direction, ['pull', 'push'], true)) {
            $this->error("Direction must be 'pull' or 'push'.");

            return self::INVALID;
        }

        $baseUrl = rtrim((string) config('services.rattil_sync.url', ''), '/');
        $secret = (string) config('services.rattil_sync.secret', '');

        if ($baseUrl === '' || $secret === '') {
            $this->error('RATTIL_SYNC_URL and RATTIL_SYNC_SECRET must be set in .env');

            return self::FAILURE;
        }

        $client = app(InfinityFreeHttpClient::class);
        $headers = [
            'X-Rattil-Sync-Secret' => $secret,
            'Accept' => 'application/json',
        ];

        try {
            if ($direction === 'push') {
                $payload = $sync->export();

                $this->info('Exported '.count($payload['tables']).' tables locally; uploading to hosting...');

                $response = $client->request(
                    'POST',
                    $baseUrl.'/internal/db-sync/import',
                    [...$headers, 'Content-Type' => 'application/json'],
                    json_encode(['tables' => $payload['tables']])
                );

                $data = json_decode($response['body'], true);

                if ($response['status'] !== 200 || ! ($data['success'] ?? false)) {
                    $this->error('Push failed (HTTP '.$response['status'].'): '.mb_strimwidth($response['body'], 0, 300));

                    return self::FAILURE;
                }

                $this->info('Push complete. Imported rows: '.json_encode($data['imported'] ?? []));

                return self::SUCCESS;
            }

            $response = $client->request('GET', $baseUrl.'/internal/db-sync/export', $headers);
            $data = json_decode($response['body'], true);

            if (
                $response['status'] !== 200
                || ! ($data['success'] ?? false)
                || ! isset($data['data']['tables'])
                || ! is_array($data['data']['tables'])
            ) {
                $this->error('Pull failed (HTTP '.$response['status'].'): '.mb_strimwidth($response['body'], 0, 300));

                return self::FAILURE;
            }

            $remoteTables = $data['data']['tables'];
            $remoteTotal = array_sum(array_map('count', $remoteTables));

            if ($remoteTotal === 0 && ! $this->option('force')) {
                $localTotal = array_sum(array_map('count', $sync->export()['tables']));

                if ($localTotal > 0) {
                    $this->error('Aborted: hosting export is empty while local has '.$localTotal.' rows. Run push first, or use --force.');

                    return self::FAILURE;
                }
            }

            $counts = $sync->import($remoteTables);

            $this->info('Pull complete. Imported rows: '.json_encode($counts));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('DB sync failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
