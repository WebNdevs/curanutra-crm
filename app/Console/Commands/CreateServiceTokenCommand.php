<?php

namespace App\Console\Commands;

use App\Models\ServiceToken;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateServiceTokenCommand extends Command
{
    protected $signature = 'crm:create-token {name} {--type=n8n}';
    protected $description = 'Generate a SHA-256 hashed Bearer service token for n8n or WordPress bridge';

    public function handle(): int
    {
        $type = (string) $this->option('type');
        if (!in_array($type, ['n8n', 'wordpress_bridge', 'internal'], true)) {
            $this->error('Invalid type. Allowed: n8n, wordpress_bridge, internal');
            return self::FAILURE;
        }

        $plain = 'cn_' . Str::random(48);
        ServiceToken::query()->create([
            'name' => (string) $this->argument('name'),
            'service_type' => $type,
            'token_hash' => hash('sha256', $plain),
            'is_active' => true,
        ]);

        $this->info('Service token created (copy now, it will never be shown again):');
        $this->line($plain);

        return self::SUCCESS;
    }
}
