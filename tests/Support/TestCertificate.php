<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

use RuntimeException;

/** A self-signed P-256 certificate for "localhost" only, written to a directory; it is also its own CA file. */
final readonly class TestCertificate
{
    private function __construct(public string $certificateFile, public string $keyFile) {}

    public static function forLocalhost(string $directory): self
    {
        $config = $directory . '/openssl.cnf';
        file_put_contents($config, implode("\n", [
            '[req]',
            'distinguished_name = dn',
            '[dn]',
            '[server]',
            'subjectAltName = DNS:localhost',
            'basicConstraints = critical, CA:TRUE',
            'keyUsage = critical, digitalSignature, keyCertSign',
            'extendedKeyUsage = serverAuth',
            '',
        ]));
        $options = ['config' => $config, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'digest_alg' => 'sha256', 'x509_extensions' => 'server'];

        $key = openssl_pkey_new($options);

        if ($key === false) {
            throw new RuntimeException('Cannot create the test key: ' . (string) openssl_error_string());
        }

        // openssl_csr_new() takes the key by reference; a copy keeps $key typed.
        $signingKey = $key;
        $request = openssl_csr_new(['commonName' => 'localhost'], $signingKey, $options);
        $certificate = $request instanceof \OpenSSLCertificateSigningRequest ? openssl_csr_sign($request, null, $key, 1, $options, random_int(1, PHP_INT_MAX)) : false;

        if ($certificate === false) {
            throw new RuntimeException('Cannot create the test certificate: ' . (string) openssl_error_string());
        }

        $self = new self($directory . '/certificate.pem', $directory . '/key.pem');
        openssl_x509_export_to_file($certificate, $self->certificateFile);
        openssl_pkey_export_to_file($key, $self->keyFile, null, $options);

        return $self;
    }
}
