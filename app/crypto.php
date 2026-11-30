<?php
// Encryption for the credential vault (libsodium secretbox, key lives in storage/config.php).

function vault_key(): string
{
    $key = base64_decode((string)config('app_key', ''), true);
    if (!$key || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        throw new RuntimeException('Vault key missing or invalid in storage/config.php');
    }
    return $key;
}

function encrypt_str(?string $plain): ?string
{
    if ($plain === null || $plain === '') {
        return null;
    }
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, vault_key()));
}

function decrypt_str(?string $enc): string
{
    if (!$enc) {
        return '';
    }
    $raw = base64_decode($enc, true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
        return '';
    }
    $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, vault_key());
    return $plain === false ? '' : $plain;
}
