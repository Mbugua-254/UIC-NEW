<?php
declare(strict_types=1);

function daily_bible_verse(): array
{
    $today = date('Y-m-d');
    $references = [
        'Psalms 23:1',
        'Psalms 34:8',
        'Psalms 37:4',
        'Psalms 46:1',
        'Psalms 46:10',
        'Psalms 55:22',
        'Psalms 91:1',
        'Psalms 121:1',
        'Proverbs 3:5',
        'Proverbs 3:6',
        'Isaiah 40:31',
        'Isaiah 41:10',
        'Jeremiah 29:11',
        'Matthew 5:14',
        'Matthew 6:33',
        'Matthew 11:28',
        'John 3:16',
        'John 14:27',
        'Romans 8:28',
        'Romans 12:2',
        '1 Corinthians 13:4',
        '2 Corinthians 5:7',
        'Galatians 5:22',
        'Ephesians 2:10',
        'Philippians 4:6',
        'Philippians 4:13',
        '2 Timothy 1:7',
        'Hebrews 11:1',
        '1 John 4:19',
        'Joshua 1:9',
    ];
    $dayOfYear = (int) date('z');
    $selectedReference = $references[$dayOfYear % count($references)];

    $stmt = db()->prepare('SELECT reference, verse_text FROM daily_verses WHERE verse_date = ?');
    $stmt->execute([$today]);
    $verse = $stmt->fetch();
    if ($verse && strcasecmp((string) $verse['reference'], $selectedReference) === 0) {
        return $verse;
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('The daily Bible verse service is unavailable.');
    }

    $url = 'https://bible-api.com/' . rawurlencode($selectedReference) . '?translation=kjv';
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($curl);
    $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || $statusCode < 200 || $statusCode >= 300) {
        error_log('Daily Bible verse request failed: HTTP ' . $statusCode . '; ' . $curlError);
        throw new RuntimeException('The daily Bible verse could not be loaded right now.');
    }

    try {
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('Daily Bible verse response was invalid: ' . $exception->getMessage());
        throw new RuntimeException('The daily Bible verse service returned an invalid response.');
    }

    if (
        !isset($data['reference'], $data['text'], $data['translation_id'])
        || $data['translation_id'] !== 'kjv'
    ) {
        throw new RuntimeException('The daily Bible verse service returned incomplete verse data.');
    }

    $stmt = db()->prepare(
        'INSERT INTO daily_verses (verse_date, reference, verse_text, translation)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE reference = VALUES(reference), verse_text = VALUES(verse_text), translation = VALUES(translation), fetched_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute([
        $today,
        (string) $data['reference'],
        trim((string) $data['text']),
        (string) ($data['translation_name'] ?? 'King James Version'),
    ]);

    $stmt = db()->prepare('SELECT reference, verse_text FROM daily_verses WHERE verse_date = ?');
    $stmt->execute([$today]);
    $verse = $stmt->fetch();
    if (!$verse) {
        throw new RuntimeException('The daily Bible verse could not be saved.');
    }

    return $verse;
}
