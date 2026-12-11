<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Signing;

use DomainException;
use DOMDocument;

/** @internal Reject external entities and DTDs before handing XML to the signer. */
final class XmlDocument
{
    public static function parse(string $xml): DOMDocument
    {
        if ($xml === '' || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $xml)) {
            throw new DomainException('An invoice XML document without a DTD or entities is required.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument;
            $doc->preserveWhiteSpace = true;
            if (! $doc->loadXML($xml, LIBXML_NONET) || $doc->doctype !== null || $doc->documentElement?->localName !== 'Invoice'
                || $doc->documentElement?->namespaceURI !== 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2') {
                throw new DomainException('Invalid UBL invoice XML.');
            }

            return $doc;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
