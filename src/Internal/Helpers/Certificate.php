<?php

/** @internal Adapted from salla/zatca; see THIRD_PARTY_NOTICES.md. */

namespace Ahmedgamal\Zatca\Internal\Helpers;

use phpseclib3\Crypt\Common\PrivateKey;
use phpseclib3\Crypt\EC;
use phpseclib3\File\X509;

/**
 * @mixin X509
 */
class Certificate
{
    protected string $plain_certificate;

    protected X509 $certificate;

    protected PrivateKey $privateKey;

    /**
     * @var string|null
     */
    public function __construct(string $certificate, #[\SensitiveParameter] string $privateKey)
    {
        $this->plain_certificate = $certificate;
        $this->certificate = (new X509);
        $this->certificate->loadX509($certificate);
        $this->privateKey = EC::loadPrivateKey($privateKey);
    }

    public function __call($name, $arguments)
    {
        return $this->certificate->{$name}(...$arguments);
    }

    public function getPrivateKey(): PrivateKey
    {
        return $this->privateKey;
    }

    public function getPlainCertificate(): string
    {
        return $this->plain_certificate;
    }

    public function getCertificate(): X509
    {
        return $this->certificate;
    }

    /**
     * Generate a hash for the certificate
     */
    public function getHash(): string
    {
        return base64_encode(hash('sha256', $this->plain_certificate));
    }

    /**
     * Get public key as plain base64 text.
     *
     * @return string
     */
    public function getPlainPublicKey()
    {
        return str_replace([
            "-----BEGIN PUBLIC KEY-----\r\n",
            "\r\n-----END PUBLIC KEY-----", "\r\n",
        ], '', $this->getCertificate()->getPublicKey()->toString('PKCS8'));
    }

    /**
     * Get the signature of certificate
     */
    public function getCertificateSignature(): string
    {
        // the X509 add one byte as prefix for the signature, we'll remove it
        return substr($this->getCurrentCert()['signature'], 1);
    }

    /**
     * The DN rerun from certificate not formatted as well , so reformat it
     */
    public function getFormattedIssuerDN(): string
    {
        $dnArray = explode(',', str_replace(
            ['0.9.2342.19200300.100.1.25', '/', ', '], ['DC', ',', ','],
            $this->certificate->getIssuerDN(X509::DN_STRING)
        )
        );

        return implode(', ', array_reverse($dnArray));
    }
}
