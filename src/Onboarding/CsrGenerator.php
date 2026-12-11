<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Onboarding;

use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Data\CsrResult;
use Ahmedgamal\Zatca\Internal\GenerateCSR;
use Ahmedgamal\Zatca\Internal\Models\CSRRequest;
use DomainException;

final class CsrGenerator
{
    public function generate(CsrData $data, string $environment, #[\SensitiveParameter] ?string $existingPrivateKey = null): CsrResult
    {
        if (! in_array($environment, ['sandbox', 'simulation', 'production'], true)) {
            throw new DomainException('Unknown CSR environment.');
        }
        $request = CSRRequest::make()->setUID($data->vatNumber)
            ->setSerialNumber($data->solutionName, $data->version, $data->serialNumber)
            ->setCommonName($data->commonName)->setOrganizationName($data->organizationName)
            ->setOrganizationalUnitName($data->organizationalUnitName)->setCountryName($data->countryCode)
            ->setRegisteredAddress($data->registeredAddress)->setBusinessCategory($data->businessCategory)
            ->setInvoiceType($data->standard, $data->simplified)->setCurrentZatcaEnv($environment);
        try {
            // Reuse source's OpenSSL configuration but control key validation and cleanup on failure too.
            $generator = (new class($request) extends GenerateCSR
            {
                public function make(#[\SensitiveParameter] ?string $existing): CsrResult
                {
                    try {
                        $key = $existing !== null ? @openssl_pkey_get_private($existing) : @openssl_pkey_new($this->opensslConfig);
                        $details = $key ? openssl_pkey_get_details($key) : false;
                        if (! $key || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'secp256k1') {
                            throw new DomainException('Invalid CSR key.');
                        }
                        $csr = @openssl_csr_new($this->data['dn'], $key, $this->opensslConfig);
                        if (! $csr || ! openssl_csr_export($csr, $pem) || ! openssl_pkey_export($key, $keyPem)) {
                            throw new DomainException('CSR generation failed.');
                        }

                        return new CsrResult($pem, $keyPem);
                    } finally {
                        if (! empty($this->opensslConfig['config'])) {
                            @unlink($this->opensslConfig['config']);
                        }
                        unset($existing, $key, $keyPem);
                    }
                }
            })->initialize();

            return $generator->make($existingPrivateKey);
        } catch (\Throwable) {
            throw new DomainException('ZATCA CSR generation failed.');
        }
    }
}
