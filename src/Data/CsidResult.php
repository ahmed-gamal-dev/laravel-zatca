<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

/** Artifacts remain private and are deliberately omitted from JSON and debug output. */
final readonly class CsidResult implements \JsonSerializable
{
    /** @internal Constructed by the API client. */
    public function __construct(
        public bool $success,
        public string $reason,
        public ?int $httpStatus = null,
        public ?string $code = null,
        #[\SensitiveParameter] private ?Credentials $issuedCredentials = null,
        #[\SensitiveParameter] private ?string $issuedCertificatePem = null,
        #[\SensitiveParameter] private ?string $issuedRequestId = null,
    ) {}

    public function credentials(): ?Credentials
    {
        return $this->issuedCredentials;
    }

    public function certificatePem(): ?string
    {
        return $this->issuedCertificatePem;
    }

    public function requestId(): ?string
    {
        return $this->issuedRequestId;
    }

    public function __debugInfo(): array
    {
        return ['success' => $this->success, 'reason' => $this->reason, 'httpStatus' => $this->httpStatus, 'code' => $this->code];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException('CSID results cannot be serialized.');
    }
}
