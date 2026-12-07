<?php

use Gesnovasalud\EnvironmentIndicator\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

function testPrivateKey(): string
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);
    openssl_pkey_export($key, $pem);

    return base64_encode($pem);
}
