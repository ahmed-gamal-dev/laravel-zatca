<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Signing;

use Ahmedgamal\Zatca\Internal\Helpers\UXML;

/** Same exclusion/canonicalization implementation as the source signer dependency. */
final class InvoiceHash
{
    public function calculate(string $xml): string
    {
        XmlDocument::parse($xml);
        $document = UXML::fromString($xml);
        $document->removeByXpath('ext:UBLExtensions');
        $document->removeByXpath('cac:Signature');
        $document->removeParentByXpath('cac:AdditionalDocumentReference/cbc:ID[. = "QR"]');

        return base64_encode(hash('sha256', $document->element()->C14N(false, false), true));
    }
}
