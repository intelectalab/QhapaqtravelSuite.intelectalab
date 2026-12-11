<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Mail\AgencyMailbox;
use Illuminate\Support\Facades\DB;

final class AgencyInbox
{
    public const KEY = 'incoming_mail';

    public const STATE = 'incoming_mail_state';

    public const SERVERS = [
        'gmail' => ['host' => 'imap.gmail.com', 'port' => 993, 'encryption' => 'ssl'],
        'outlook' => ['host' => 'outlook.office365.com', 'port' => 993, 'encryption' => 'ssl'],
        'zoho' => ['host' => 'imap.zoho.com', 'port' => 993, 'encryption' => 'ssl'],
    ];

    public const FIRST_DAYS = 2;

    public const FIRST_DAYS_OPTIONS = [1, 2, 3, 7, 14, 30];

    public function __construct(private readonly TenantSettings $settings, private readonly AgencyMailbox $mailbox) {}

    public function firstDays(?array $config = null): int
    {
        $days = (int) (($config ?? $this->config())['first_days'] ?? self::FIRST_DAYS);

        return in_array($days, self::FIRST_DAYS_OPTIONS, true) ? $days : self::FIRST_DAYS;
    }

    public function config(): array
    {
        return (array) ($this->settings->section(AgencyMailbox::SECTION)[self::KEY] ?? []);
    }

    public function state(): array
    {
        return (array) ($this->settings->section(AgencyMailbox::SECTION)[self::STATE] ?? []);
    }

    public function enabled(): bool
    {
        return ($this->config()['enabled'] ?? false) === true && $this->connection() !== null;
    }

    public function connection(?array $config = null): ?array
    {
        $raw = $this->mailbox->raw();
        $password = $this->mailbox->password($raw);
        $address = mb_strtolower(trim((string) ($raw['address'] ?? '')));
        $provider = (string) ($raw['provider'] ?? '');
        $config ??= $this->config();

        if ($address === '' || $password === '') {
            return null;
        }

        $server = self::SERVERS[$provider] ?? ['host' => trim((string) ($config['host'] ?? '')), 'port' => (int) ($config['port'] ?? 0), 'encryption' => (string) ($config['encryption'] ?? 'ssl')];

        if ($server['host'] === '' || $server['port'] <= 0) {
            return null;
        }

        return [...$server, 'username' => $address, 'password' => $password, 'folder' => trim((string) ($config['folder'] ?? '')) ?: 'INBOX', 'address' => $address];
    }

    public function summary(): array
    {
        $config = $this->config();
        $state = $this->state();
        $raw = $this->mailbox->raw();
        $provider = (string) ($raw['provider'] ?? '');
        $address = (string) ($raw['address'] ?? '');

        return [
            'status' => match (true) {
                $address === '' || ! $this->mailbox->active($raw) => 'sin_correo',
                ($config['enabled'] ?? false) !== true => 'apagado',
                ($state['last_status'] ?? null) === 'error' => 'error',
                default => 'leyendo',
            },
            'address' => $address,
            'provider' => $provider ?: null,
            'preset' => isset(self::SERVERS[$provider]),
            'host' => $config['host'] ?? (self::SERVERS[$provider]['host'] ?? null),
            'port' => isset($config['port']) ? (int) $config['port'] : (self::SERVERS[$provider]['port'] ?? null),
            'encryption' => $config['encryption'] ?? (self::SERVERS[$provider]['encryption'] ?? 'ssl'),
            'folder' => $config['folder'] ?? 'INBOX',
            'first_days' => $this->firstDays($config),
            'checked_at' => $state['checked_at'] ?? null,
            'last_status' => $state['last_status'] ?? null,
            'last_error' => $state['last_error'] ?? null,
            'received_total' => (int) ($state['received_total'] ?? 0),
            'last_received_at' => $state['last_received_at'] ?? null,
        ];
    }

    public function store(array $config, User $actor): void
    {
        $section = $this->settings->section(AgencyMailbox::SECTION);
        $this->settings->save(AgencyMailbox::SECTION, [...$section, self::KEY => $config], $actor);
    }

    public function forget(User $actor): void
    {
        $section = $this->settings->section(AgencyMailbox::SECTION);
        unset($section[self::KEY], $section[self::STATE]);
        $this->settings->save(AgencyMailbox::SECTION, $section, $actor);
    }

    public function remember(array $state): void
    {
        $merged = [...$this->state(), ...$state];
        $updated = DB::update("update sys_settings set values = jsonb_set(values, '{".self::STATE."}', ?::jsonb, true), updated_at = now() where section = ?", [json_encode($merged, JSON_UNESCAPED_UNICODE), AgencyMailbox::SECTION]);

        if ($updated === 0) {
            DB::table('sys_settings')->insert(['section' => AgencyMailbox::SECTION, 'values' => json_encode([self::STATE => $merged], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
    }
}
