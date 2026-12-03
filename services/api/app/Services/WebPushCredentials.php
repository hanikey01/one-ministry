<?php

namespace App\Services;

use App\Models\MinistrySetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Minishlink\WebPush\VAPID;

final class WebPushCredentials
{
    /** @return array{subject: string, public_key: string, private_key: string}|null */
    public function get(): ?array
    {
        if (! class_exists(VAPID::class) || ! Schema::hasTable('web_push_credentials') || ! Schema::hasTable('ministry_settings')) return null;
        $setting = MinistrySetting::find(MinistrySetting::SINGLETON_ID);
        if (! $setting) return null;

        $row = DB::table('web_push_credentials')->where('id', 1)->first();
        if (! $row) {
            $keys = VAPID::createVapidKeys();
            $contact = $setting->contact_email ?: 'webpush@'.$setting->public_domain;
            DB::table('web_push_credentials')->insertOrIgnore([
                'id' => 1, 'subject' => 'mailto:'.$contact,
                'public_key' => $keys['publicKey'],
                'private_key_encrypted' => Crypt::encryptString($keys['privateKey']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('web_push_credentials')->where('id', 1)->first();
        }

        return $row ? [
            'subject' => $row->subject,
            'public_key' => $row->public_key,
            'private_key' => Crypt::decryptString($row->private_key_encrypted),
        ] : null;
    }
}
