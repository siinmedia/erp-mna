<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use Throwable;

class SseService
{
    /**
     * Menerbitkan event real-time ke tabel realtime_events.
     */
    public static function publish(string $eventType, string $requiredPermission, string $title, string $message, ?array $payload = null): void
    {
        try {
            Database::getInstance()->execute(
                'INSERT INTO realtime_events (event_type, required_permission, title, message, payload, actor_id)
                 VALUES (:type, :perm, :title, :msg, :payload, :uid)',
                [
                    'type'    => $eventType,
                    'perm'    => $requiredPermission,
                    'title'   => $title,
                    'msg'     => $message,
                    'payload' => $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
                    'uid'     => Auth::id(),
                ]
            );
        } catch (Throwable) {
            // Mengabaikan kegagalan SSE agar tidak mengganggu transaksi data utama
        }
    }

    /**
     * Mengirim satu batch event; EventSource menyambung ulang untuk batch berikutnya.
     */
    public static function stream(): void
    {
        Auth::requireAuth();

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // Nonaktifkan kompresi dan limit eksekusi
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('X-Accel-Buffering: no');
        header('Connection: keep-alive');

        $lastEventId = 0;
        if (!empty($_SERVER['HTTP_LAST_EVENT_ID'])) {
            $lastEventId = (int) $_SERVER['HTTP_LAST_EVENT_ID'];
        }

        echo "retry: 3000\n\n";
        echo "event: connected\ndata: " . json_encode(['ok' => true, 'time' => date('H:i:s')]) . "\n\n";
        flush();

        $db = Database::getInstance();

        $events = $db->fetchAll(
            'SELECT * FROM realtime_events WHERE id > :last_id ORDER BY id ASC LIMIT 10',
            ['last_id' => $lastEventId]
        );

        foreach ($events as $ev) {
            $lastEventId = (int) $ev['id'];

            if (!Gate::allows($ev['required_permission'])) {
                echo "id: {$lastEventId}\n\n";
                continue;
            }

            $data = [
                'id'      => $ev['id'],
                'type'    => $ev['event_type'],
                'title'   => $ev['title'],
                'message' => $ev['message'],
                'payload' => !empty($ev['payload']) ? json_decode((string) $ev['payload'], true) : null,
                'time'    => date('H:i', strtotime((string) $ev['created_at'])),
            ];

            echo "id: {$ev['id']}\n";
            echo "event: {$ev['event_type']}\n";
            echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        }

        if ($events === []) {
            echo ': heartbeat ' . time() . "\n\n";
        }

        flush();
    }
}
