<?php

namespace App\Domain\Sales\ValueObjects;

use DateTimeImmutable;
use InvalidArgumentException;

final class AgreementSignature
{
    public readonly string $signatureSvg;
    public readonly ?string $signerName;
    public readonly DateTimeImmutable $signedAt;

    public function __construct(
        string $signatureSvg,
        ?string $signerName = null,
        ?DateTimeImmutable $signedAt = null
    ) {
        $trimmed = trim($signatureSvg);
        if ($trimmed === '') {
            throw new InvalidArgumentException("Signature data cannot be empty.");
        }

        $this->signatureSvg = $trimmed;
        $this->signerName = $signerName ? trim($signerName) : null;
        $this->signedAt = $signedAt ?? new DateTimeImmutable('now');
    }
}
