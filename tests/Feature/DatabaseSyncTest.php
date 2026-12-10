<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InfinityFreeHttpClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.rattil_sync.secret' => 'sync-test-secret',
            'services.rattil_sync.url' => 'https://example.com/api/v1',
        ]);
    }

    public function test_export_requires_the_sync_secret(): void
    {
        $this->getJson('/api/v1/internal/db-sync/export')->assertUnauthorized();

        $this->getJson('/api/v1/internal/db-sync/export', [
            'X-Rattil-Sync-Secret' => 'wrong-secret',
        ])->assertUnauthorized();
    }

    public function test_export_with_secret_returns_seeded_rows(): void
    {
        User::factory()->create(['username' => 'sync-export-user']);

        $this->getJson('/api/v1/internal/db-sync/export', [
            'X-Rattil-Sync-Secret' => 'sync-test-secret',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.tables.users.0.username', 'sync-export-user');
    }

    public function test_import_replaces_rows_but_preserves_excluded_tables(): void
    {
        $user = User::factory()->create(['username' => 'before-import']);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'test-token',
            'token' => hash('sha256', 'plain-token'),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $replacement = User::factory()->make(['username' => 'after-import'])->getAttributes();
        $replacement['id'] = 987654;

        $this->postJson('/api/v1/internal/db-sync/import', [
            'tables' => [
                'users' => [$replacement],
                'personal_access_tokens' => [],
            ],
        ], [
            'X-Rattil-Sync-Secret' => 'sync-test-secret',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('imported.users', 1);

        $this->assertDatabaseHas('users', ['username' => 'after-import']);
        $this->assertDatabaseMissing('users', ['username' => 'before-import']);

        // Excluded from sync: the pre-existing token row must survive.
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
    }

    public function test_pull_command_imports_rows_from_hosting_response(): void
    {
        User::factory()->create(['username' => 'before-pull']);

        $replacement = User::factory()->make(['username' => 'after-pull'])->getAttributes();
        $replacement['id'] = 123456;

        $this->bindStubClient([
            'status' => 200,
            'body' => json_encode([
                'success' => true,
                'data' => [
                    'exported_at' => now()->toIso8601String(),
                    'tables' => ['users' => [$replacement]],
                ],
            ]),
        ]);

        $this->artisan('rattil:db-sync pull')->assertExitCode(0);

        $this->assertDatabaseHas('users', ['username' => 'after-pull']);
        $this->assertDatabaseMissing('users', ['username' => 'before-pull']);
    }

    public function test_pull_command_refuses_an_empty_remote_export(): void
    {
        User::factory()->create(['username' => 'keep-me']);

        $this->bindStubClient([
            'status' => 200,
            'body' => json_encode([
                'success' => true,
                'data' => [
                    'exported_at' => now()->toIso8601String(),
                    'tables' => ['users' => []],
                ],
            ]),
        ]);

        $this->artisan('rattil:db-sync pull')->assertExitCode(1);

        $this->assertDatabaseHas('users', ['username' => 'keep-me']);
    }

    public function test_http_client_pipes_the_request_through_the_helper_process(): void
    {
        $helperPath = tempnam(sys_get_temp_dir(), 'sync-helper-').'.cjs';

        file_put_contents($helperPath, <<<'JS'
let data = '';
process.stdin.on('data', (c) => data += c);
process.stdin.on('end', () => {
  const req = JSON.parse(data);
  process.stdout.write(JSON.stringify({ status: 200, body: 'echo:' + req.method + ':' + req.url }));
});
JS);

        try {
            $client = new InfinityFreeHttpClient('node', $helperPath);

            $response = $client->request('POST', 'https://example.com/api/v1/internal/db-sync/import', [
                'X-Rattil-Sync-Secret' => 'sync-test-secret',
            ], '{"tables":{}}');

            $this->assertSame(200, $response['status']);
            $this->assertSame('echo:POST:https://example.com/api/v1/internal/db-sync/import', $response['body']);
        } finally {
            @unlink($helperPath);
        }
    }

    /**
     * @param  array{status: int, body: string}  $response
     */
    private function bindStubClient(array $response): void
    {
        $stub = new class($response) extends InfinityFreeHttpClient
        {
            public function __construct(private array $stubResponse)
            {
                parent::__construct('node');
            }

            public function request(string $method, string $url, array $headers = [], ?string $body = null): array
            {
                return $this->stubResponse;
            }
        };

        $this->app->instance(InfinityFreeHttpClient::class, $stub);
    }
}
