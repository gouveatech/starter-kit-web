<?php

declare(strict_types=1);

namespace App\Mail;

use App\Auth\Row;
use App\Database\Database;
use App\Security\SecretBox;
use GouveaTech\Mailer\Mailer;
use GouveaTech\Mailer\Message;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Messages waiting to be sent. A request only writes here, so its duration does not depend on a mail server and
 * does not tell whether an account exists. scripts/send-mail.php sends them. The content is encrypted: it
 * carries the password reset link.
 */
final class Outbox
{
    private const PURPOSE = 'mail-outbox';
    private const LEASE_SECONDS = 300;
    private const MAXIMUM_ATTEMPTS = 5;

    public function __construct(private readonly Database $database, private readonly SecretBox $box)
    {
    }

    public function add(
        string $recipient,
        string $subject,
        #[\SensitiveParameter] string $text,
        int $expiresAt,
    ): void {
        $record = bin2hex(random_bytes(16));
        $this->database->connection()->table('mail_outbox')->insert([
            'record' => $record,
            'payload' => $this->box->seal(
                json_encode(['to' => $recipient, 'subject' => $subject, 'text' => $text], JSON_THROW_ON_ERROR),
                self::PURPOSE,
                $record,
            ),
            'expires_at' => $expiresAt,
            'attempts' => 0,
            'claimed_at' => 0,
        ]);
    }

    /**
     * Sends what is waiting. A message is claimed before it is sent, so two workers never take the same one, and
     * it is deleted once accepted, expired or refused too many times.
     *
     * @return array{sent: int, failed: int}
     */
    public function send(Mailer $mailer, string $from, LoggerInterface $logger, int $limit = 50): array
    {
        $connection = $this->database->connection();
        $now = time();
        $connection->executeStatement(
            'DELETE FROM mail_outbox WHERE expires_at <= ? OR attempts >= ?',
            [$now, self::MAXIMUM_ATTEMPTS],
        );
        $rows = $connection->select(
            'SELECT id, record, payload FROM mail_outbox WHERE claimed_at <= ? ORDER BY id LIMIT ' . max(1, $limit),
            [$now - self::LEASE_SECONDS],
        );
        $result = ['sent' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            $id = Row::integer($row, 'id');
            $claimed = $connection->executeStatement(
                'UPDATE mail_outbox SET claimed_at = ?, attempts = attempts + 1 WHERE id = ? AND claimed_at <= ?',
                [$now, $id, $now - self::LEASE_SECONDS],
            );
            if ($claimed !== 1) {
                continue;
            }
            try {
                $message = json_decode(
                    $this->box->open(Row::string($row, 'payload'), self::PURPOSE, Row::string($row, 'record')),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
                if (!is_array($message) || !is_string($message['to'] ?? null)
                    || !is_string($message['subject'] ?? null) || !is_string($message['text'] ?? null)
                ) {
                    throw new \UnexpectedValueException('A queued message is incomplete.');
                }
                $mailer->send(Message::create()->from($from)->to($message['to'])
                    ->subject($message['subject'])->text($message['text']));
                $connection->executeStatement('DELETE FROM mail_outbox WHERE id = ?', [$id]);
                $result['sent']++;
            } catch (Throwable $failure) {
                // Only the class: a server answer may quote the recipient.
                $logger->error('A message could not be sent.', ['failure' => $failure::class]);
                $connection->executeStatement('UPDATE mail_outbox SET claimed_at = 0 WHERE id = ?', [$id]);
                $result['failed']++;
            }
        }

        return $result;
    }
}
