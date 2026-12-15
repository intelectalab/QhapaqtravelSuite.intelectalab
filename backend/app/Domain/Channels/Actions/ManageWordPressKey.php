<?php

declare(strict_types=1);

namespace App\Domain\Channels\Actions;

use App\Domain\Channels\Support\WordPressPlugin;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageWordPressKey
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function generate(User $actor): array
    {
        $config = DB::table('channel_widget_config')->lockForUpdate()->first(['id', 'plugin_key_hash', 'plugin_key_hint']);

        if ($config === null) {
            throw ApiException::conflict('WEB-BR-01', 'El widget todavía no está configurado para esta agencia.');
        }

        $secret = Str::random(40);
        $hint = substr($secret, -4);
        $now = now()->utc();

        DB::table('channel_widget_config')->where('id', $config->id)->update([
            'plugin_key_hash' => WordPressPlugin::hash($secret),
            'plugin_key_hint' => $hint,
            'plugin_key_created_at' => $now,
            'plugin_key_created_by' => $actor->getKey(),
            'updated_by' => $actor->getKey(),
            'updated_at' => $now,
        ]);

        $before = $config->plugin_key_hash !== null ? '…'.$config->plugin_key_hint : null;
        $this->audit->log('Widget web', 'clave_wordpress', $before === null ? 'crear_clave' : 'regenerar_clave', $before, '…'.$hint);

        return ['code' => WordPressPlugin::code($secret), 'hint' => $hint, 'created_at' => $now->toIso8601String(), 'replaced' => $before !== null];
    }

    public function revoke(User $actor): array
    {
        $config = DB::table('channel_widget_config')->lockForUpdate()->first(['id', 'plugin_key_hash', 'plugin_key_hint']);

        if ($config === null || $config->plugin_key_hash === null) {
            throw ApiException::conflict('WEB-BR-05', 'La agencia no tiene una clave de conexión de WordPress activa.');
        }

        DB::table('channel_widget_config')->where('id', $config->id)->update([
            'plugin_key_hash' => null,
            'plugin_key_hint' => null,
            'plugin_key_created_at' => null,
            'plugin_key_created_by' => null,
            'updated_by' => $actor->getKey(),
            'updated_at' => now()->utc(),
        ]);

        $this->audit->log('Widget web', 'clave_wordpress', 'revocar_clave', '…'.$config->plugin_key_hint, null);

        return ['revoked' => true];
    }
}
