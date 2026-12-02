<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

final class GenerateWebPushKeysCommand extends Command
{
    protected $signature = 'notifications:generate-vapid-keys';
    protected $description = 'Generate one installation-owned VAPID keypair for browser notifications.';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $this->warn('Store the private key in the installation environment; it will not be shown again by the application.');
        $this->line('WEB_PUSH_VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('WEB_PUSH_VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
