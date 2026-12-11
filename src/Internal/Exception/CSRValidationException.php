<?php

/** @internal Adapted from salla/zatca; see THIRD_PARTY_NOTICES.md. */

namespace Ahmedgamal\Zatca\Internal\Exception;

class CSRValidationException extends \Exception
{
    public function __construct(string $message, int $code)
    {
        parent::__construct('The given data was invalid::'.$message, $code);
    }
}
