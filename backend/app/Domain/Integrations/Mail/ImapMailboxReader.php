<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Mail;

use App\Domain\Integrations\Contracts\MailboxReader;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

final class ImapMailboxReader implements MailboxReader
{
    private const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    public function problem(array $connection): ?string
    {
        try {
            $client = $this->client($connection);
            $client->connect();
            $folder = $client->getFolderByPath((string) $connection['folder']);
            $client->disconnect();

            return $folder === null ? 'La carpeta «'.$connection['folder'].'» no existe en tu correo.' : null;
        } catch (Throwable $exception) {
            return self::explain($exception, $connection);
        }
    }

    public function fetch(array $connection, int $afterUid, ?int $uidValidity, string $since, int $limit): array
    {
        $client = $this->client($connection);

        try {
            $client->connect();
        } catch (Throwable $exception) {
            throw new RuntimeException(self::explain($exception, $connection), 0, $exception);
        }

        try {
            $folder = $client->getFolderByPath((string) $connection['folder']) ?? throw new RuntimeException('La carpeta «'.$connection['folder'].'» no existe en tu correo.');
            $status = (array) $folder->examine();
            $validity = isset($status['uidvalidity']) ? (int) $status['uidvalidity'] : null;
            $query = $folder->query()->leaveUnread()->setFetchOrder('asc')->setFetchBody(true);
            $query = $afterUid > 0 && $validity !== null && $validity === $uidValidity
                ? $query->whereUid(($afterUid + 1).':*')
                : $query->since(Carbon::parse($since));
            $messages = [];

            foreach ($query->limit($limit)->get() as $message) {
                if ((int) $message->getUid() <= $afterUid && $validity === $uidValidity) {
                    continue;
                }

                $messages[] = $this->payload($message);
            }

            return ['uidvalidity' => $validity, 'messages' => $messages];
        } finally {
            $client->disconnect();
        }
    }

    private function payload(Message $message): array
    {
        $from = $message->getFrom()->first();
        $attachments = [];

        foreach ($message->getAttachments() as $attachment) {
            $content = (string) $attachment->getContent();

            if ($content === '' || strlen($content) > self::MAX_ATTACHMENT_BYTES || count($attachments) >= 5) {
                continue;
            }

            $attachments[] = ['file_name' => mb_substr((string) ($attachment->getName() ?: 'adjunto'), 0, 200), 'mime' => mb_substr((string) ($attachment->getMimeType() ?: 'application/octet-stream'), 0, 100), 'content' => base64_encode($content)];
        }

        $id = trim((string) $message->getMessageId());

        return [
            'uid' => (int) $message->getUid(),
            'message_id' => $id !== '' ? $id : 'imap-'.$message->getUid().'@kipucontrol',
            'from' => $from === null ? '' : trim(((string) ($from->personal ?? '')).' <'.((string) ($from->mail ?? '')).'>'),
            'to' => array_map(fn ($address) => (string) ($address->mail ?? ''), $message->getTo()->all()),
            'subject' => (string) $message->getSubject(),
            'text' => $message->hasTextBody() ? (string) $message->getTextBody() : null,
            'html' => $message->hasHTMLBody() ? (string) $message->getHTMLBody() : null,
            'in_reply_to' => (string) $message->getInReplyTo() ?: null,
            'references' => (string) $message->getReferences() ?: null,
            'date' => $message->getDate()->first()?->toIso8601String(),
            'attachments' => $attachments,
        ];
    }

    private function client(array $connection): Client
    {
        return (new ClientManager(['options' => ['fetch_order' => 'asc', 'soft_fail' => true]]))->make([
            'host' => (string) $connection['host'],
            'port' => (int) $connection['port'],
            'encryption' => $connection['encryption'] === 'none' ? false : (string) $connection['encryption'],
            'validate_cert' => true,
            'username' => (string) $connection['username'],
            'password' => (string) $connection['password'],
            'protocol' => 'imap',
            'timeout' => 20,
        ]);
    }

    private static function explain(Throwable $exception, array $connection): string
    {
        $message = mb_strtolower($exception->getMessage());

        return match (true) {
            str_contains($message, 'auth') || str_contains($message, 'login') || str_contains($message, 'credentials') => 'El servidor rechazó el usuario o la clave de aplicación. Revisa que IMAP esté habilitado en tu correo.',
            str_contains($message, 'timed out') || str_contains($message, 'timeout') => 'El servidor '.$connection['host'].' no respondió a tiempo. Revisa el servidor y el puerto.',
            str_contains($message, 'certificate') || str_contains($message, 'ssl') => 'No se pudo establecer la conexión cifrada con '.$connection['host'].'. Revisa el cifrado y el puerto.',
            default => 'No se pudo conectar con '.$connection['host'].':'.$connection['port'].'.',
        };
    }
}
