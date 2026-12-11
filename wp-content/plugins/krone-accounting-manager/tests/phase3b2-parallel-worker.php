<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__, 4) . '/wp-load.php';
require_once dirname(__DIR__) . '/includes/class-invoice-mailer.php';

try {
    $mailer = new Krone_Invoice_Mailer(new Krone_Invoice_Store());
    $result = $mailer->requestSend(
        (int) ($argv[1] ?? 0),
        (string) ($argv[2] ?? ''),
        (string) ($argv[3] ?? 'de'),
        (string) ($argv[4] ?? ''),
        0,
        (bool) ($argv[5] ?? false)
    );
    echo wp_json_encode(['status' => (string) ($result['status'] ?? '')]) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
