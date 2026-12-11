<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Signing;

use Ahmedgamal\Zatca\Data\SignedInvoice;
use Ahmedgamal\Zatca\Internal\Helpers\Certificate;
use Ahmedgamal\Zatca\Internal\Models\InvoiceSign;
use Ahmedgamal\Zatca\Qr\Tlv;
use DomainException;
use DOMXPath;

/** In-memory signing only. No certificate lookup, persistence, logging or API call. */
final class InvoiceSigner
{
    public function sign(string $unsignedXml, #[\SensitiveParameter] string $certificatePemOrToken, #[\SensitiveParameter] string $privateKeyPem): SignedInvoice
    {
        $stage = 'xml';
        try {
            $doc = XmlDocument::parse($unsignedXml);
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
            $uuid = $xpath->evaluate('string(/*/cbc:UUID)');
            if (! is_string($uuid) || $uuid === '') {
                throw new DomainException('Missing invoice UUID.');
            }
            $stage = 'certificate';
            $body = CertificateNormalizer::derBase64($certificatePemOrToken);
            $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($body, 64, "\n")."-----END CERTIFICATE-----\n";
            $stage = 'key_pair';
            $key = @openssl_pkey_get_private($privateKeyPem);
            $details = $key ? openssl_pkey_get_details($key) : false;
            if (! $key || ! $details || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC
                || ($details['ec']['curve_name'] ?? null) !== 'secp256k1' || ! @openssl_x509_check_private_key($pem, $key)) {
                throw new DomainException('Invalid key pair.');
            }
            $stage = 'xml_signature';
            $certificate = new Certificate($body, $privateKeyPem);
            $signed = (new InvoiceSign($unsignedXml, $certificate))->sign();
            $signedDoc = XmlDocument::parse($signed->getInvoice());
            $signature = $signedDoc->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'SignatureValue')->item(0)?->textContent;
            $stage = 'integrity';
            if (! $signature || (new InvoiceHash)->calculate($signed->getInvoice()) !== $signed->getHash()) {
                throw new DomainException('Inconsistent invoice hash.');
            }
            // Decode strictly to detect an overlong one-byte TLV field from the dependency.
            Tlv::decode($signed->getQRCode());

            return new SignedInvoice($signed->getInvoice(), $signed->getHash(), $signed->getQRCode(), $signature, $uuid);
        } catch (\Throwable) {
            throw new DomainException('ZATCA invoice signing failed ['.$stage.'].');
        } finally {
            unset($key, $details, $certificate, $privateKeyPem, $certificatePemOrToken);
        }
    }
}
