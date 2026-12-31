<?php
// backend/config/token_saver.php
// Global "Save Tokens" mode toggle shared across all LLM/Gemini features.

function startsmart_tokenSaverFilePath(): string
{
    $dir = __DIR__ . '/../storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/token_saver.json';
}

function startsmart_isTokenSaverEnabled(): bool
{
    $path = startsmart_tokenSaverFilePath();
    if (!is_file($path)) {
        return false;
    }
    $data = @json_decode((string) @file_get_contents($path), true);
    return is_array($data) && !empty($data['saveTokens']);
}

function startsmart_setTokenSaverEnabled(bool $enabled): bool
{
    $path = startsmart_tokenSaverFilePath();
    $payload = json_encode([
        'saveTokens' => $enabled,
        'updatedAt' => date('Y-m-d H:i:s'),
    ], JSON_PRETTY_PRINT);
    return @file_put_contents($path, $payload) !== false;
}
