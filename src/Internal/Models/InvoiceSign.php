<?php

/** @internal Adapted from salla/zatca; see THIRD_PARTY_NOTICES.md. */

namespace Ahmedgamal\Zatca\Internal\Models;

use Ahmedgamal\Zatca\Internal\Helpers\Certificate;
use Ahmedgamal\Zatca\Internal\Helpers\UblExtension;
use Ahmedgamal\Zatca\Internal\Helpers\UXML;
use Ahmedgamal\Zatca\Qr\QrCode;

class InvoiceSign
{
    /**
     * @var string
     */
    protected $xmlInvoice;

    /**
     * @var Certificate
     */
    protected $certificate;

    /** @var UXML */
    protected $xmlDom;

    protected $digitalSignature;

    protected $invoiceHash;

    public function __construct(string $xmlInvoice, Certificate $certificate)
    {
        $this->certificate = $certificate;
        $this->xmlInvoice = $xmlInvoice;
    }

    public function sign(): Invoice
    {
        $this->xmlDom = UXML::fromString($this->xmlInvoice);

        /**
         * remove unwanted tags
         *
         * @link https://zatca.gov.sa/ar/E-Invoicing/Introduction/Guidelines/Documents/E-invoicing%20Detailed%20Technical%20Guidelines.pdf
         * @link page 53
         */
        $this->xmlDom->removeByXpath('ext:UBLExtensions');
        $this->xmlDom->removeByXpath('cac:Signature');
        $this->xmlDom->removeParentByXpath('cac:AdditionalDocumentReference/cbc:ID[. = "QR"]');

        $invoiceHashBinary = hash('sha256', $this->xmlDom->element()->C14N(false, false), true);

        $this->invoiceHash = base64_encode($invoiceHashBinary);

        /**
         * @link https://zatca.gov.sa/ar/E-Invoicing/Introduction/Guidelines/Documents/E-invoicing%20Detailed%20Technical%20Guidelines.pdf
         * @link page 53
         */
        $this->digitalSignature = base64_encode(
            $this->certificate->getPrivateKey()->sign($invoiceHashBinary)
        );

        $ublExtension = (new UblExtension)
            ->setCertificate($this->certificate)
            ->setInvoiceHash($this->invoiceHash)
            ->setDigitalSignature($this->digitalSignature)
            ->populateUblSignature();

        $QRCode = $this->generateQRCode();

        $signedInvoice = str_replace(
            [
                '<cbc:ProfileID>',
                '<cac:AccountingSupplierParty>',
            ],
            [
                '<ext:UBLExtensions>'.$ublExtension.'</ext:UBLExtensions>'.PHP_EOL.'    <cbc:ProfileID>',
                $this->getQRNode($QRCode).PHP_EOL.'    <cac:AccountingSupplierParty>',
            ], $this->xmlDom->asXML());

        // after replace we want to remove any blank line from invoice.
        return new Invoice(
            preg_replace('/^[ \t]*[\r\n]+/m', '', $signedInvoice),
            $this->invoiceHash,
            $QRCode
        );
    }

    private function generateQRCode(): string
    {
        $issueDate = $this->xmlDom->get('cbc:IssueDate')->asText();
        $issueTime = $this->xmlDom->get('cbc:IssueTime')->asText();
        $issueTime = stripos($issueTime, 'Z') === false ? $issueTime.'Z' : $issueTime;
        $type = $this->xmlDom->get('cbc:InvoiceTypeCode');
        $simplified = $type && str_starts_with($type->element()->getAttribute('name'), '02');

        return QrCode::phase2(
            $this->xmlDom->get('cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName')->asText(),
            $this->xmlDom->get('cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID')->asText(),
            $issueDate.'T'.$issueTime,
            $this->xmlDom->get('cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount')->asText(),
            $this->xmlDom->get('cac:TaxTotal')->asText(),
            $this->invoiceHash,
            $this->digitalSignature,
            base64_decode($this->certificate->getPlainPublicKey(), true),
            $simplified ? $this->certificate->getCertificateSignature() : null,
        );
    }

    /**
     * Dont edit this string , will effect the signature of invoice
     */
    private function getQRNode(string $QRCode): string
    {
        return "<cac:AdditionalDocumentReference>
        <cbc:ID>QR</cbc:ID>
        <cac:Attachment>
            <cbc:EmbeddedDocumentBinaryObject mimeCode=\"text/plain\">$QRCode</cbc:EmbeddedDocumentBinaryObject>
        </cac:Attachment>
    </cac:AdditionalDocumentReference>
    <cac:Signature>
        <cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID>
        <cbc:SignatureMethod>urn:oasis:names:specification:ubl:dsig:enveloped:xades</cbc:SignatureMethod>
    </cac:Signature>";
    }
}
