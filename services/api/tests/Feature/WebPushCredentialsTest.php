<?php

namespace Tests\Feature;

use App\Models\MinistrySetting;
use App\Services\WebPushCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebPushCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_generates_and_reuses_encrypted_credentials(): void
    {
        MinistrySetting::create([
            'id' => MinistrySetting::SINGLETON_ID, 'name' => 'Hope',
            'public_domain' => 'hope.example.test', 'contact_email' => 'hello@hope.example.test',
            'timezone' => 'Africa/Lagos',
        ]);

        $first = app(WebPushCredentials::class)->get();
        $second = app(WebPushCredentials::class)->get();
        $stored = DB::table('web_push_credentials')->first();

        $this->assertSame($first, $second);
        $this->assertSame('mailto:hello@hope.example.test', $first['subject']);
        $this->assertSame($first['public_key'], $stored->public_key);
        $this->assertStringNotContainsString($first['private_key'], $stored->private_key_encrypted);
        $this->assertSame(1, DB::table('web_push_credentials')->count());
    }

}
