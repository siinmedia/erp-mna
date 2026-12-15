<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$result = App\Services\LeadSyncService::sync();

if (empty($result['ok'])) {
    fwrite(STDERR, (string) ($result['message'] ?? 'Sinkronisasi lead gagal.') . PHP_EOL);
    exit(1);
}

printf(
    "Lead sync berhasil: %d diproses, %d baru, %d diperbarui.%s",
    (int) ($result['total_fetched'] ?? 0),
    (int) ($result['inserted_count'] ?? 0),
    (int) ($result['updated_count'] ?? 0),
    PHP_EOL
);
