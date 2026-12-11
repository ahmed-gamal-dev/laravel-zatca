<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

/** A received response and an accepted invoice are distinct outcomes. */
final readonly class InvoiceResponse
{
    /** @param list<ValidationMessage> $messages
     *  @internal Constructed by ResponseParser.
     */
    public function __construct(
        public bool $received,
        public bool $accepted,
        public string $reason,
        public string $status,
        public array $messages = [],
        public ?int $httpStatus = null,
        public ?string $errorCategory = null,
        public ?string $reportingStatus = null,
        public ?string $clearanceStatus = null,
        public ?string $clearedInvoice = null,
    ) {}

    /** @return list<ValidationMessage> */
    public function errors(): array
    {
        return array_values(array_filter($this->messages, static fn (ValidationMessage $message): bool => $message->severity === 'error'));
    }

    /** @return list<ValidationMessage> */
    public function warnings(): array
    {
        return array_values(array_filter($this->messages, static fn (ValidationMessage $message): bool => $message->severity === 'warning'));
    }
}
