<?php

declare(strict_types=1);

namespace ProductVisualise\Helpers;

/** Hand-written: a downloaded invoice, as Merchant::downloadInvoice() answers it. */
final class InvoiceFile
{
    /**
     * @param string      $contentType `application/pdf` or `text/csv`, as the API sent it.
     * @param string|null $filename    From Content-Disposition, when the API gave one.
     * @param string      $bytes       The file exactly as sent.
     */
    public function __construct(
        public readonly string $contentType,
        public readonly ?string $filename,
        public readonly string $bytes,
    ) {
    }
}
