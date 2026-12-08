<?php

namespace Tests\Feature;

use Tests\TestCase;

class VersionEndpointTest extends TestCase
{
    public function test_it_returns_the_release_identity_without_session(): void
    {
        config([
            'app.release' => 'v2.5.14',
            'app.commit' => 'b6bc015abcde',
            'app.built_at' => '2026-12-08T16:00:00Z',
        ]);

        $response = $this->get('/version');

        $response->assertOk()
            ->assertExactJson([
                'release' => 'v2.5.14',
                'commit' => 'b6bc015abcde',
                'built_at' => '2026-12-08T16:00:00Z',
            ])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertEmpty($response->headers->getCookies(), 'no session cookie');
    }

    public function test_it_reports_unknown_outside_a_deploy_build(): void
    {
        config(['app.release' => 'unknown', 'app.commit' => 'unknown', 'app.built_at' => null]);

        $this->get('/version')->assertOk()
            ->assertExactJson(['release' => 'unknown', 'commit' => 'unknown', 'built_at' => null]);
    }
}
