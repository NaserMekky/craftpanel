#!/usr/bin/env php
<?php

/**
 * Generate the Ed25519 keypair used to sign CraftPanel PRO licenses.
 *
 *   php packages/pro/tools/generate-signing-key.php \
 *       --private=/secure/path/pro-signing.key
 *
 * The private key never belongs in the repository. Put its base64 value in the
 * CRAFTPANEL_PRO_SIGNING_KEY environment variable on your release machine, and
 * publish the public key through config/pro.php.
 */

declare(strict_types=1);

$options = getopt('', ['private::', 'public::', 'force']);

$privatePath = $options['private'] ?? null;
$publicPath = $options['public'] ?? null;

if (! is_string($privatePath) || trim($privatePath) === '') {
    fwrite(STDERR, "Usage: php tools/generate-signing-key.php --private=/secure/path/pro-signing.key [--public=/path/pro-signing.pub] [--force]\n");
    exit(1);
}

if (is_file($privatePath) && ! isset($options['force'])) {
    fwrite(STDERR, "Refusing to overwrite {$privatePath}; pass --force if you are sure.\n");
    exit(1);
}

$keypair = sodium_crypto_sign_keypair();
$publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));
$secretKey = base64_encode(sodium_crypto_sign_secretkey($keypair));

if (file_put_contents($privatePath, $secretKey."\n") === false) {
    fwrite(STDERR, "Could not write {$privatePath}\n");
    exit(1);
}

@chmod($privatePath, 0600);

if (is_string($publicPath) && trim($publicPath) !== '') {
    if (file_put_contents($publicPath, $publicKey."\n") === false) {
        fwrite(STDERR, "Could not write {$publicPath}\n");
        exit(1);
    }

    @chmod($publicPath, 0644);
}

echo "Private key: {$privatePath} (0600)\n";

if (is_string($publicPath) && trim($publicPath) !== '') {
    echo "Public key:  {$publicPath}\n";
}

echo "\nPublic key (base64):\n{$publicKey}\n";
echo "\nUse it in packages/pro/config/pro.php as license.public_key, or in\n";
echo "CRAFTPANEL_PRO_LICENSE_PUBLIC_KEY on licensed installations.\n";
