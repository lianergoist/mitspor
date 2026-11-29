<?php
declare(strict_types=1);

require_once __DIR__ . '/rate_limit.php';

/*
 * Delingsnøgler til links: ruter og spor (&share=), grupper (&share=),
 * livesendinger (&k=) og "Del alle mine ruter" (kort.php?alle=).
 *
 * Nye nøgler er 8 tegn fra a–z og 0–9 (36^8 ≈ 2,8 · 10^12 muligheder).
 * Store bogstaver bruges ikke, fordi databasens sortering ikke skelner
 * mellem store og små bogstaver. Ældre nøgler (48 hex-tegn) virker
 * fortsat, så links, der allerede er sendt ud, ikke går i stykker.
 *
 * Forkerte nøgler tælles pr. IP (share_token_check()), så man ikke kan
 * prøve sig frem.
 */

const SHARE_TOKEN_LENGTH = 8;
const SHARE_TOKEN_ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';
const SHARE_TOKEN_FAIL_MAX = 30;
const SHARE_TOKEN_FAIL_WINDOW_SECONDS = 600;

/** Ny kryptografisk tilfældig delingsnøgle. */
function share_token_new(): string
{
    $max = strlen(SHARE_TOKEN_ALPHABET) - 1;
    $token = '';
    for ($i = 0; $i < SHARE_TOKEN_LENGTH; $i++) {
        $token .= SHARE_TOKEN_ALPHABET[random_int(0, $max)];
    }
    return $token;
}

/** Har nøglen et gyldigt format (ny kort eller gammel lang)? */
function share_token_valid_format(string $token): bool
{
    return (bool) preg_match('/^(?:[a-z0-9]{8}|[0-9a-f]{48})$/', $token);
}

/**
 * Passer den angivne nøgle til den gemte? Tom nøgle giver altid false.
 * En forkert nøgle tælles; efter for mange forkerte fra samme IP
 * afvises alle nøgler et stykke tid.
 */
function share_token_check(?string $stored, string $given): bool
{
    if ($given === '') {
        return false;
    }
    $ip = client_ip();
    if (!rate_limit_allow('share_token_fail', $ip, SHARE_TOKEN_FAIL_MAX, SHARE_TOKEN_FAIL_WINDOW_SECONDS)) {
        return false;
    }
    $ok = $stored !== null && $stored !== '' && share_token_valid_format($given) && hash_equals($stored, $given);
    if (!$ok) {
        rate_limit_record('share_token_fail', $ip, null);
    }
    return $ok;
}

/**
 * Gem en ny nøgle med $sql (som skal have :token), og prøv igen med en
 * ny nøgle, hvis den mod forventning allerede findes (UNIQUE-nøglen).
 */
function share_token_store(PDO $pdo, string $sql, array $params): string
{
    $stmt = $pdo->prepare($sql);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $token = share_token_new();
        try {
            $stmt->execute(['token' => $token] + $params);
            return $token;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    throw new RuntimeException('Kunne ikke lave en unik delingsnøgle.');
}
