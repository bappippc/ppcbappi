<?php
// Encryption for the credential vault. Key lives in storage/config.php.
// Uses libsodium (secretbox) when available, otherwise OpenSSL AES-256-GCM.
// Stored values are prefixed so either engine can read what the other wrote: "s1:" sodium, "o1:" openssl.

function vault_key(): string
{
    $key = base64_decode((string)config('app_key', ''), true);
    if (!$key || strlen($key) !== 32) {
        throw new RuntimeException('Vault key missing or invalid in storage/config.php');
    }
    return $key;
}

function crypto_available(): bool
{
    return function_exists('sodium_crypto_secretbox') || in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
}

function encrypt_str(?string $plain): ?string
{
    if ($plain === null || $plain === '') {
        return null;
    }
    $key = vault_key();
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'crm-vault', 16);
    if ($cipher === false) {
        throw new RuntimeException('Encryption failed');
    }
    return 'o1:' . base64_encode($iv . $tag . $cipher);
}

function decrypt_str(?string $enc): string
{
    if (!$enc) {
        return '';
    }
    $key = vault_key();
    $engine = substr($enc, 0, 3);
    $raw = base64_decode(in_array($engine, ['s1:', 'o1:'], true) ? substr($enc, 3) : $enc, true);
    if ($raw === false) {
        return '';
    }
    if ($engine === 'o1:') {
        if (strlen($raw) < 29) return '';
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'crm-vault');
        return $plain === false ? '' : $plain;
    }
    if (!function_exists('sodium_crypto_secretbox_open') || strlen($raw) <= 24) {
        return '';
    }
    $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
    return $plain === false ? '' : $plain;
}
