<?php
declare(strict_types=1);

function phase3b2Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function phase3b2Api(string $path): string
{
    $socket = stream_socket_client('tcp://127.0.0.1:10000', $errno, $error, 3, STREAM_CLIENT_CONNECT);
    if (!$socket) {
        throw new RuntimeException('Mailpit API ist nicht erreichbar: ' . $error);
    }
    stream_set_timeout($socket, 3);
    fwrite($socket, "GET " . $path . " HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\nAccept: application/json\r\n\r\n");
    $response = stream_get_contents($socket, 2 * 1024 * 1024);
    fclose($socket);
    if (!is_string($response) || strpos($response, "HTTP/1.1 200") !== 0) {
        throw new RuntimeException('Mailpit API lieferte keinen HTTP-200-Status für ' . $path . '.');
    }
    $parts = preg_split("/\r\n\r\n/", $response, 2);
    $headers = strtolower((string) ($parts[0] ?? ''));
    $body = (string) ($parts[1] ?? '');
    if (strpos($headers, 'transfer-encoding: chunked') !== false) {
        $decoded = '';
        while (($lineEnd = strpos($body, "\r\n")) !== false) {
            $length = hexdec(trim(substr($body, 0, $lineEnd)));
            $body = substr($body, $lineEnd + 2);
            if ($length === 0) {
                break;
            }
            if (strlen($body) < $length + 2) throw new RuntimeException('Unvollständige Mailpit-Chunk-Antwort.');
            $decoded .= substr($body, 0, $length);
            $body = substr($body, $length + 2);
        }
        $body = $decoded;
    }

    return $body;
}

function phase3b2ApiJson(string $path): array
{
    $decoded = json_decode(phase3b2Api($path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Mailpit API-Antwort ist kein JSON-Objekt.');
    }

    return $decoded;
}

function phase3b2VerifyMail(array $rows, string $recipient, string $subject, array $document): array
{
    $matched = null;
    foreach ($rows as $row) {
        $addresses = array_column((array) ($row['To'] ?? []), 'Address');
        if (in_array($recipient, $addresses, true) && ($row['Subject'] ?? '') === $subject) {
            $matched = $row;
            break;
        }
    }
    phase3b2Assert(is_array($matched) && !empty($matched['ID']), 'Testnachricht fehlt in Mailpit: ' . $recipient);
    $detail = phase3b2ApiJson('/api/v1/message/' . rawurlencode((string) $matched['ID']));
    phase3b2Assert(($detail['From']['Address'] ?? '') === 'rechnung@example.test', 'Absenderadresse in Mailpit weicht ab.');
    phase3b2Assert(($detail['From']['Name'] ?? '') === 'Hotel Krone', 'Absendername in Mailpit weicht ab.');
    phase3b2Assert(($detail['To'][0]['Address'] ?? '') === $recipient, 'Empfänger in Mailpit weicht ab.');
    phase3b2Assert(($detail['Subject'] ?? '') === $subject, 'Betreff in Mailpit weicht ab.');
    phase3b2Assert(stripos((string) ($detail['HTML'] ?? ''), '<html') !== false, 'HTML-Darstellung wurde nicht an Mailpit übertragen.');
    phase3b2Assert(stripos((string) ($detail['HTML'] ?? ''), (string) $document['invoice_number']) !== false, 'HTML-Nachricht enthält die Rechnungsnummer nicht.');
    $attachments = $detail['Attachments'] ?? [];
    phase3b2Assert(count($attachments) === 1, 'Mailpit-Nachricht enthält nicht exakt einen PDF-Anhang.');
    $attachment = $attachments[0];
    $fileName = (string) ($attachment['FileName'] ?? '');
    phase3b2Assert($fileName === $document['invoice_number'] . '.pdf', 'PDF-Anhang hat einen unerwarteten Dateinamen.');
    phase3b2Assert(($attachment['ContentType'] ?? '') === 'application/pdf', 'PDF-Anhang hat einen unerwarteten MIME-Typ.');
    phase3b2Assert((int) ($attachment['Size'] ?? 0) === (int) $document['pdf_bytes'], 'PDF-Anhanggröße stimmt nicht mit dem Archiv überein.');
    $partId = (string) ($attachment['PartID'] ?? '');
    phase3b2Assert($partId !== '', 'Mailpit-Anhang hat keine Part-ID.');
    $attachedPdf = phase3b2Api('/api/v1/message/' . rawurlencode((string) $matched['ID']) . '/part/' . rawurlencode($partId));
    phase3b2Assert(hash('sha256', $attachedPdf) === $document['pdf_sha256'], 'PDF-Anhanghash stimmt nicht mit dem archivierten Original überein.');

    return [
        'id' => (string) $matched['ID'],
        'recipient' => $recipient,
        'subject' => $subject,
        'filename' => $fileName,
        'sha256' => hash('sha256', $attachedPdf),
    ];
}
