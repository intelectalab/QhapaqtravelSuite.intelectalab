<?php

declare(strict_types=1);

namespace App\Domain\Admin\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

final class NotificationCreated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public bool $afterCommit = true;

    public string $queue = 'notifications';

    public function __construct(
        public readonly string $tenantId,
        public readonly string $userId,
        public readonly string $code,
        public readonly string $subject,
        public readonly ?string $event,
    ) {}

    public static function channelName(string $tenantId, string $userId): string
    {
        return "tenant.{$tenantId}.user.{$userId}";
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelName($this->tenantId, $this->userId))];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return ['code' => $this->code, 'subject' => $this->subject, 'event' => $this->event];
    }
}
