<?php
declare(strict_types=1);

function daily_bible_verse(): array
{
    $today = date('Y-m-d');
    $stmt = db()->prepare('SELECT reference, verse_text FROM daily_verses WHERE verse_date = ?');
    $stmt->execute([$today]);
    $verse = $stmt->fetch();
    if ($verse) {
        return $verse;
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('The daily Bible verse service is unavailable.');
    }

    $curl = curl_init('https://bible-api.com/data/kjv/random');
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

    $randomVerse = $data['random_verse'] ?? null;
    if (
        !is_array($randomVerse)
        || !isset($randomVerse['book'], $randomVerse['chapter'], $randomVerse['verse'], $randomVerse['text'])
    ) {
        throw new RuntimeException('The daily Bible verse service returned incomplete verse data.');
    }

    $reference = $randomVerse['book'] . ' ' . $randomVerse['chapter'] . ':' . $randomVerse['verse'];
    $stmt = db()->prepare(
        'INSERT IGNORE INTO daily_verses (verse_date, reference, verse_text, translation)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$today, $reference, trim((string) $randomVerse['text']), 'King James Version']);

    $stmt = db()->prepare('SELECT reference, verse_text FROM daily_verses WHERE verse_date = ?');
    $stmt->execute([$today]);
    $verse = $stmt->fetch();
    if (!$verse) {
        throw new RuntimeException('The daily Bible verse could not be saved.');
    }

    return $verse;
}
