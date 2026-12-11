<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppVersionTest extends TestCase
{
    public function test_app_version_endpoint_is_public_and_returns_latest_version_info(): void
    {
        $response = $this->getJson('/api/v1/app/version');

        $response->assertOk()
            ->assertJsonStructure(['version_code', 'version_name', 'apk_url', 'release_notes', 'force_update'])
            ->assertJsonPath('version_code', (int) config('rattil_app.latest_version_code'))
            ->assertJsonPath('version_name', (string) config('rattil_app.latest_version_name'))
            ->assertJsonPath('apk_url', (string) config('rattil_app.apk_url'));
    }

    public function test_app_version_reflects_configured_values(): void
    {
        config([
            'rattil_app.latest_version_code' => 7,
            'rattil_app.latest_version_name' => '2.3',
            'rattil_app.apk_url' => 'https://example.test/download/rattil-2.3.apk',
            'rattil_app.release_notes' => 'إصلاحات جديدة',
            'rattil_app.force_update' => true,
        ]);

        $this->getJson('/api/v1/app/version')
            ->assertOk()
            ->assertJsonPath('version_code', 7)
            ->assertJsonPath('version_name', '2.3')
            ->assertJsonPath('apk_url', 'https://example.test/download/rattil-2.3.apk')
            ->assertJsonPath('release_notes', 'إصلاحات جديدة')
            ->assertJsonPath('force_update', true);
    }
}
